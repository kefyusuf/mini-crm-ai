<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * A synthetic, opt-in queue drill. No user/customer/ticket payload.
 *
 * Scenario recover: throw on the first attempt and complete on the second.
 * Scenario fail: throw on every attempt and verify Laravel's failure path.
 * The Laravel queue worker, not this class, performs the retry/release.
 */
final class QueueDrillJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    public function __construct(
        public readonly string $drillId,
        public readonly string $scenario,
    ) {
        if (! in_array($scenario, ['recover', 'fail'], true)) {
            throw new InvalidArgumentException('Unsupported queue drill scenario.');
        }
    }

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(): void
    {
        $redis = Redis::connection('default');
        $prefix = 'mini-crm:queue-drill:'.$this->drillId;

        $attempt = (int) $redis->incr($prefix.':attempts');
        $redis->expire($prefix.':attempts', 900);

        if ($this->scenario === 'fail' || $attempt === 1) {
            // Include only the synthetic drill UUID for precise correlation with
            // failed_jobs.exception. Never include customer data or credentials.
            throw new RuntimeException('Intentional synthetic queue drill exception [drill='.$this->drillId.']');
        }

        $redis->setex($prefix.':state', 900, 'completed');
    }

    public function failed(?Throwable $exception): void
    {
        // Laravel calls failed() after attempts have been exhausted.
        // The queue failure provider separately records a failed_jobs row.
        Redis::connection('default')->setex(
            'mini-crm:queue-drill:'.$this->drillId.':state',
            900,
            'failed',
        );
    }
}
