<?php

namespace Tests\Feature\Ai;

use App\Contracts\TicketAnalysisProvider;
use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ExternalAnalysisException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class ProcessTicketAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function pendingAnalysis(): AiAnalysis
    {
        $ticket = Ticket::factory()->create([
            'subject' => 'Synthetic subject',
            'description' => 'Synthetic description',
            'status' => 'open',
            'priority' => 'high',
        ]);
        $user = User::factory()->create();

        return AiAnalysis::create([
            'ticket_id' => $ticket->id,
            'requested_by' => $user->id,
            'active_ticket_id' => $ticket->id,
            'status' => 'pending',
        ]);
    }

    public function test_job_completes_a_synthetic_analysis_without_updating_ticket(): void
    {
        $analysis = $this->pendingAnalysis();
        $provider = Mockery::mock(TicketAnalysisProvider::class);

        $provider->shouldReceive('analyze')->once()
            ->with('Synthetic subject', 'Synthetic description')
            ->andReturn([
                'summary' => 'Synthetic recommendation for human review.',
                'suggested_category' => 'general',
                'suggested_priority' => 'normal',
            ]);

        $job = new ProcessTicketAnalysis($analysis->id);
        $this->assertSame(3, $job->tries);
        $this->assertSame(20, $job->timeout);

        $job->handle($provider);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'completed',
            'active_ticket_id' => null,
            'suggested_category' => 'general',
            'suggested_priority' => 'normal',
        ]);
        $this->assertNotNull($analysis->fresh()->completed_at);
        $this->assertSame('high', $analysis->ticket->fresh()->priority);
        $this->assertSame('open', $analysis->ticket->fresh()->status);

        // Redelivery is harmless after completion.
        $job->handle($provider);
    }

    public function test_provider_exception_returns_to_pending_for_bounded_retry(): void
    {
        $analysis = $this->pendingAnalysis();
        $provider = Mockery::mock(TicketAnalysisProvider::class);

        $provider->shouldReceive('analyze')->once()
            ->andThrow(new RuntimeException('Synthetic provider unavailable'));

        try {
            (new ProcessTicketAnalysis($analysis->id))->handle($provider);
            $this->fail('Provider failure should cause a queue retry.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic provider unavailable', $exception->getMessage());
        }

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'pending',
            'active_ticket_id' => $analysis->ticket_id,
        ]);
    }

    public function test_uncertain_external_outcome_is_terminal_and_redelivery_never_calls_provider_again(): void
    {
        $analysis = $this->pendingAnalysis();
        $provider = Mockery::mock(TicketAnalysisProvider::class);
        $provider->shouldReceive('analyze')->once()->andThrow(new ExternalAnalysisException);
        $job = new ProcessTicketAnalysis($analysis->id);
        $job->handle($provider);
        $this->assertDatabaseHas('ai_analyses', ['id' => $analysis->id, 'status' => 'failed',
            'error_code' => 'analysis_failed', 'active_ticket_id' => null]);
        $job->handle($provider);
    }

    public function test_exhausted_job_stores_safe_terminal_code_and_frees_active_slot(): void
    {
        $analysis = $this->pendingAnalysis();
        $job = new ProcessTicketAnalysis($analysis->id);

        $job->failed(new RuntimeException('Sensitive exception text must not be stored'));

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'failed',
            'error_code' => 'analysis_failed',
            'active_ticket_id' => null,
        ]);
        $this->assertNotNull($analysis->fresh()->completed_at);
        $this->assertDatabaseMissing('ai_analyses', [
            'id' => $analysis->id,
            'summary' => 'Sensitive exception text must not be stored',
        ]);
    }

    public function test_invalid_provider_output_does_not_store_unbounded_data(): void
    {
        $analysis = $this->pendingAnalysis();
        $provider = Mockery::mock(TicketAnalysisProvider::class);
        $provider->shouldReceive('analyze')->once()
            ->andReturn([
                'summary' => str_repeat('X', 1000),
                'suggested_category' => 'untrusted-category',
                'suggested_priority' => 'critical',
            ]);

        $this->expectException(RuntimeException::class);

        try {
            (new ProcessTicketAnalysis($analysis->id))->handle($provider);
        } finally {
            $this->assertDatabaseHas('ai_analyses', [
                'id' => $analysis->id,
                'status' => 'pending',
                'active_ticket_id' => $analysis->ticket_id,
            ]);
        }
    }

    public function test_fake_provider_has_no_remote_dependency_and_no_personal_output(): void
    {
        $provider = app(TicketAnalysisProvider::class);

        $this->assertSame([
            'summary' => 'Synthetic analysis only. Operator review required.',
            'suggested_category' => 'general',
            'suggested_priority' => 'normal',
        ], $provider->analyze('Sensitive subject', 'Sensitive description'));
    }
}
