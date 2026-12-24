<?php

namespace App\Jobs;

use App\Contracts\TicketAnalysisProvider;
use App\Models\AiAnalysis;
use App\Services\ExternalAnalysisException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class ProcessTicketAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    public function __construct(public readonly int $analysisId) {}

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(TicketAnalysisProvider $provider): void
    {
        // A delivered duplicate must not overwrite completed/failed results.
        // The conditional update acts as a claim in PostgreSQL and SQLite.
        $claimed = AiAnalysis::query()
            ->whereKey($this->analysisId)
            ->where('status', 'pending')
            ->update(['status' => 'processing']);

        if ($claimed !== 1) {
            return;
        }

        try {
            $analysis = AiAnalysis::query()->with('ticket')->findOrFail($this->analysisId);

            // Only allowlisted ticket fields reach the provider. Never pass a
            // Customer/User model, notes, email, phone or credentials.
            $result = $provider->analyze(
                $analysis->ticket->subject,
                $analysis->ticket->description,
            );

            if (! $this->validResult($result)) {
                throw new RuntimeException('Invalid ticket analysis result schema.');
            }

            AiAnalysis::query()
                ->whereKey($this->analysisId)
                ->where('status', 'processing')
                ->update([
                    'status' => 'completed',
                    'active_ticket_id' => null,
                    'summary' => $result['summary'],
                    'suggested_category' => $result['suggested_category'],
                    'suggested_priority' => $result['suggested_priority'],
                    'error_code' => null,
                    'completed_at' => now(),
                    'provenance' => json_encode($result['provenance'] ?? ['kind' => 'synthetic', 'provider' => 'fake', 'prompt_revision' => 'fake-v1']),
                ]);
        } catch (ExternalAnalysisException) {
            // An uncertain external outcome may already have incurred cost.
            // Terminal failure prevents a queue retry from making a second call.
            $this->failed(null);
        } catch (Throwable $exception) {
            // Make transient failures eligible for the next worker attempt.
            // Retry limits and backoff are owned by Horizon/this job.
            AiAnalysis::query()
                ->whereKey($this->analysisId)
                ->where('status', 'processing')
                ->update(['status' => 'pending']);

            // Do not log model input or exception content in application code.
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        // Only a generic code is persisted. Exception text, prompt text,
        // customer data and provider output are never copied into this table.
        AiAnalysis::query()
            ->whereKey($this->analysisId)
            ->whereIn('status', ['pending', 'processing'])
            ->update([
                'status' => 'failed',
                'active_ticket_id' => null,
                'error_code' => 'analysis_failed',
                'completed_at' => now(),
            ]);
    }

    private function validResult(array $result): bool
    {
        return isset($result['summary'], $result['suggested_category'], $result['suggested_priority'])
            && is_string($result['summary'])
            && mb_strlen($result['summary']) <= 600
            && $result['summary'] !== ''
            && in_array($result['suggested_category'], ['general', 'technical', 'billing'], true)
            && in_array($result['suggested_priority'], ['low', 'normal', 'high'], true);
    }
}
