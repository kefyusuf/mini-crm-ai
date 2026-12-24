<?php

namespace App\Console\Commands;

use App\Models\AiAnalysis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Manual, local-only escape hatch for an abandoned pending/processing row.
 *
 * This does NOT retry or remove a Redis job. Operators must first stop the
 * worker and inspect the exact analysis ID. A delayed delivery will no-op
 * because ProcessTicketAnalysis claims ONLY status=pending.
 */
final class FailStaleTicketAnalysis extends Command
{
    private const MINIMUM_AGE_MINUTES = 10;

    protected $signature = 'crm:analysis-fail-stale
        {analysisId : Exact numeric ai_analyses primary key}
        {--confirm-worker-paused : Confirm the queue worker is stopped and this analysis is abandoned}
        {--apply : Apply the single-row terminal transition; otherwise preview only}';

    protected $description = 'Local-only manual recovery for ONE abandoned AI analysis';

    public function handle(): int
    {
        $isLocal = app()->environment('local')
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === 'db';

        $isolatedTests = app()->environment('testing')
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:';

        if (! $isLocal && ! $isolatedTests) {
            $this->error('Only local Docker PostgreSQL or isolated SQLite tests are allowed.');

            return self::FAILURE;
        }

        $id = (string) $this->argument('analysisId');

        if (! ctype_digit($id) || (int) $id < 1 || (string) (int) $id !== $id) {
            $this->error('Supply one valid positive analysis ID.');

            return self::FAILURE;
        }

        $analysis = AiAnalysis::query()->find((int) $id);

        if ($analysis === null) {
            $this->error('No analysis exists for this ID.');

            return self::FAILURE;
        }

        $threshold = now()->subMinutes(self::MINIMUM_AGE_MINUTES);

        if (! in_array($analysis->status, ['pending', 'processing'], true)
            || $analysis->active_ticket_id === null
            || $analysis->updated_at === null
            || $analysis->updated_at->greaterThan($threshold)) {
            $this->error('Analysis is terminal, not active, or is too recent for manual recovery.');

            return self::FAILURE;
        }

        // Preview is the default. No queue push, delete, retry-all or database
        // changes are made until both --apply and --confirm-worker-paused.
        if (! $this->option('apply')) {
            $this->line('PREVIEW_ANALYSIS='.$id.' STATUS='.$analysis->status
                .' MIN_AGE_MINUTES='.self::MINIMUM_AGE_MINUTES);

            return self::SUCCESS;
        }

        if (! $this->option('confirm-worker-paused')) {
            $this->error('Stop the worker and pass --confirm-worker-paused with --apply.');

            return self::FAILURE;
        }

        // Recheck all safeguards atomically in case the worker changed the
        // state between preview and the write.
        $updated = DB::transaction(fn (): int => AiAnalysis::query()
            ->whereKey((int) $id)
            ->whereIn('status', ['pending', 'processing'])
            ->whereNotNull('active_ticket_id')
            ->where('updated_at', '<=', $threshold)
            ->update([
                'status' => 'failed',
                'active_ticket_id' => null,
                'error_code' => 'analysis_abandoned',
                'completed_at' => now(),
            ]));

        if ($updated !== 1) {
            $this->error('State changed before recovery; no row was updated.');

            return self::FAILURE;
        }

        $this->line('FAILED_STALE_ANALYSIS='.$id.' CHANGED_ROWS=1');

        return self::SUCCESS;
    }
}
