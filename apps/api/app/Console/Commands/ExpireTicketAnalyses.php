<?php

namespace App\Console\Commands;

use App\Models\AiAnalysis;
use Illuminate\Console\Command;

final class ExpireTicketAnalyses extends Command
{
    private const DEADLINE_MINUTES = 10;

    protected $signature = 'crm:analysis-expire';

    protected $description = 'Fail ticket analyses that exceeded the processing deadline';

    public function handle(): int
    {
        $now = now();
        // Keep this transition atomic with worker completion and release the
        // active ticket slot in the same write. No Redis access is needed.
        $expired = AiAnalysis::query()
            ->whereIn('status', ['pending', 'processing'])
            ->whereNotNull('active_ticket_id')
            ->where('created_at', '<=', $now->copy()->subMinutes(self::DEADLINE_MINUTES))
            ->update([
                'status' => 'failed',
                'active_ticket_id' => null,
                'error_code' => 'analysis_timed_out',
                'completed_at' => $now,
            ]);

        $this->info("Expired ticket analyses: {$expired}");

        return self::SUCCESS;
    }
}
