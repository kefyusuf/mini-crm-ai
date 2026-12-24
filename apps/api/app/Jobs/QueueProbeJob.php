<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;

/**
 * An intentionally synthetic job used only to prove real Redis queue delivery.
 * No customer, ticket, user, or credential payload is serialized.
 */
final class QueueProbeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    public function __construct(public readonly string $probeId) {}

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(): void
    {
        // The probe expires automatically; PostgreSQL is never written.
        Redis::connection('default')->setex(
            'mini-crm:queue-probe:'.$this->probeId,
            120,
            'completed',
        );
    }
}
