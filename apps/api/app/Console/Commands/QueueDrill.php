<?php

namespace App\Console\Commands;

use App\Jobs\QueueDrillJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Explicit opt-in, synthetic-only integration drill.
 *
 * The fail scenario intentionally creates one failed_jobs row in the existing
 * local development database; it never touches customer, ticket or user rows.
 */
final class QueueDrill extends Command
{
    protected $signature = 'crm:queue-drill
        {scenario? : recover or fail}
        {--check= : Check the UUID returned by an earlier drill dispatch}';

    protected $description = 'Run a controlled Redis/Horizon retry/failure drill (local only)';

    public function handle(): int
    {
        $isLocal = app()->environment('local')
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === 'db';

        // Testing is supported for Queue::fake()-based verification only.
        // The existing TestCase guard rejects anything except in-memory SQLite.
        $isIsolatedTest = app()->environment('testing')
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:';

        if (! $isLocal && ! $isIsolatedTest) {
            $this->error('The drill requires local Docker PostgreSQL or isolated tests.');

            return self::FAILURE;
        }

        if (config('queue.connections.redis.driver') !== 'redis') {
            $this->error('Redis queue connection is not configured.');

            return self::FAILURE;
        }

        $check = $this->option('check');

        if ($check !== null) {
            if (! is_string($check) || ! Str::isUuid($check)) {
                $this->error('The --check option must contain a valid drill UUID.');

                return self::FAILURE;
            }

            $prefix = 'mini-crm:queue-drill:'.$check;
            $redis = Redis::connection('default');
            $state = $redis->get($prefix.':state');
            $attempts = (int) ($redis->get($prefix.':attempts') ?? 0);

            // Queue payloads serialize job arguments (base64), so the drill
            // UUID is not guaranteed to appear as plaintext in failed_jobs.payload.
            // Use the synthetic exception marker instead; keep this read-only.
            if ($state === 'failed') {
                $persisted = DB::table('failed_jobs')
                    ->where('exception', 'like', '%[drill='.$check.']%')
                    ->exists();

                $this->line('FAILED '.$check.' ATTEMPTS='.$attempts
                    .' PERSISTED='.($persisted ? 'yes' : 'no'));

                return self::SUCCESS;
            }

            $this->line(
                ($state === 'completed' ? 'COMPLETED' : 'PENDING_OR_EXPIRED')
                .' '.$check.' ATTEMPTS='.$attempts
            );

            return self::SUCCESS;
        }

        $scenario = $this->argument('scenario');

        if (! is_string($scenario) || ! in_array($scenario, ['recover', 'fail'], true)) {
            $this->error('Specify recover or fail. No jobs were dispatched.');

            return self::FAILURE;
        }

        // Terminal failures intentionally exercise Laravel's failed-job store.
        // Do not start such a drill without the expected local PostgreSQL sink.
        if ($scenario === 'fail' && (
            ! $isLocal
            || config('queue.failed.driver') !== 'database-uuids'
            || config('queue.failed.database') !== 'pgsql'
        )) {
            $this->error('Terminal failure drill requires the local PostgreSQL failed_jobs store.');

            return self::FAILURE;
        }

        $drillId = (string) Str::uuid();

        QueueDrillJob::dispatch($drillId, $scenario)
            ->onConnection('redis')
            ->onQueue('default')
            ->afterCommit();

        $this->line('DISPATCHED '.strtoupper($scenario).' '.$drillId);

        return self::SUCCESS;
    }
}
