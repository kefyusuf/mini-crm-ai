<?php

namespace App\Console\Commands;

use App\Jobs\QueueProbeJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Safe local smoke command. Explicitly chooses the Redis queue even when the
 * default queue connection remains "database".
 */
final class QueueProbe extends Command
{
    protected $signature = 'crm:queue-probe {--check= : UUID returned from a previous dispatch}';

    protected $description = 'Dispatch or check a synthetic Redis queue probe (local only)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Queue probes are disabled outside local/testing environments.');

            return self::FAILURE;
        }

        if (config('queue.connections.redis.driver') !== 'redis') {
            $this->error('The Redis queue connection is not configured.');

            return self::FAILURE;
        }

        $check = $this->option('check');

        if ($check !== null) {
            if (! is_string($check) || ! Str::isUuid($check)) {
                $this->error('The --check option must contain a valid probe UUID.');

                return self::FAILURE;
            }

            $result = Redis::connection('default')->get('mini-crm:queue-probe:'.$check);

            $this->line($result === 'completed' ? 'COMPLETED '.$check : 'PENDING_OR_EXPIRED '.$check);

            return self::SUCCESS;
        }

        $probeId = (string) Str::uuid();

        QueueProbeJob::dispatch($probeId)
            ->onConnection('redis')
            ->onQueue('default')
            ->afterCommit();

        $this->line('DISPATCHED '.$probeId);

        return self::SUCCESS;
    }
}
