<?php

namespace Tests\Feature\Ai;

use App\Services\ExternalAnalysisException;
use App\Services\OpenAiTicketAnalysisProvider;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class OpenAiTicketAnalysisTest extends TestCase
{
    #[DataProvider('rejectedPayloads')]
    public function test_refusal_incomplete_and_invalid_outputs_are_rejected_without_retry(array $payload): void
    {
        config(['analysis.external_enabled' => true, 'analysis.synthetic_inputs_confirmed' => true,
            'analysis.api_key' => 'test-only-key', 'analysis.model' => 'test-model']);
        // One fake per test: repeated Http::fake() calls keep serving the first stub.
        Http::fake(['*' => Http::response($payload)]);
        try {
            app(OpenAiTicketAnalysisProvider::class)->analyze('Sample', 'Synthetic fixture');
            $this->fail('Invalid output was accepted');
        } catch (ExternalAnalysisException $exception) {
            $this->assertSame('External analysis unavailable; operator review required.', $exception->getMessage());
        }
        Http::assertSentCount(1);
        $this->assertSame($payload, Http::recorded()[0][1]->json());
    }

    public static function rejectedPayloads(): array
    {
        $output = fn (array $content): array => ['status' => 'completed', 'output' => [['content' => [$content]]]];

        return [
            'incomplete' => [['status' => 'incomplete', 'output' => []]],
            'refusal' => [$output(['type' => 'refusal'])],
            'invalid JSON' => [$output(['type' => 'output_text', 'text' => '{invalid'])],
            'oversized summary' => [$output(['type' => 'output_text', 'text' => json_encode([
                'summary' => str_repeat('x', 601), 'suggested_category' => 'technical', 'suggested_priority' => 'high',
            ])])],
        ];
    }

    public function test_zero_budget_prevents_http_entirely(): void
    {
        config(['analysis.external_enabled' => true, 'analysis.synthetic_inputs_confirmed' => true,
            'analysis.api_key' => 'test-only-key', 'analysis.model' => 'test-model', 'analysis.daily_limit' => 0]);
        Http::fake();
        try {
            app(OpenAiTicketAnalysisProvider::class)->analyze('Sample', 'Synthetic fixture');
            $this->fail('Zero budget was ignored');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }

    public function test_external_provider_requires_explicit_synthetic_input_opt_in(): void
    {
        Http::preventStrayRequests();
        $this->expectException(RuntimeException::class);
        app(OpenAiTicketAnalysisProvider::class)->analyze('Sample', 'Synthetic fixture');
    }

    public function test_structured_response_is_bounded_redacted_and_has_provenance(): void
    {
        config(['analysis.external_enabled' => true, 'analysis.synthetic_inputs_confirmed' => true,
            'analysis.api_key' => 'test-only-key', 'analysis.model' => 'test-model', 'analysis.daily_limit' => 10]);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'id' => 'resp_fixture', 'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode([
                'summary' => 'Synthetic issue summary.', 'suggested_category' => 'technical', 'suggested_priority' => 'normal',
            ])]]]],
            'usage' => ['input_tokens' => 20, 'output_tokens' => 30],
        ])]);
        $result = app(OpenAiTicketAnalysisProvider::class)->analyze('Contact demo@example.test', 'Call +90 555 000 00 00');
        $this->assertSame('technical', $result['suggested_category']);
        $this->assertSame('model', $result['provenance']['kind']);
        $this->assertSame(20, $result['provenance']['input_tokens']);
        Http::assertSent(function ($request): bool {
            $body = $request->body();

            return ! str_contains($body, 'demo@example.test') && ! str_contains($body, '555 000')
                && $request['store'] === false && $request['max_output_tokens'] === 400
                && $request['text']['format']['strict'] === true;
        });
    }

    public function test_provider_failure_never_exposes_upstream_body_or_retries(): void
    {
        config(['analysis.external_enabled' => true, 'analysis.synthetic_inputs_confirmed' => true,
            'analysis.api_key' => 'test-only-key', 'analysis.model' => 'test-model']);
        Http::fake(['*' => Http::response(['error' => 'SECRET_CANARY'], 429)]);
        try {
            app(OpenAiTicketAnalysisProvider::class)->analyze('Sample', 'Synthetic fixture');
            $this->fail('Expected a safe failure');
        } catch (RuntimeException $exception) {
            $this->assertSame('External analysis unavailable; operator review required.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        Http::assertSentCount(1);
    }
}
