<?php

namespace Tests\Feature\Queue;

use App\Http\Middleware\EnsureLocalHorizonAccess;
use App\Jobs\QueueProbeJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class RedisQueueFoundationTest extends TestCase
{
    public function test_redis_jobs_wait_for_database_commit(): void
    {
        $this->assertSame('redis', config('queue.connections.redis.driver'));
        $this->assertTrue(config('queue.connections.redis.after_commit'));
        $this->assertSame(90, config('queue.connections.redis.retry_after'));
    }

    public function test_probe_dispatches_only_to_the_explicit_redis_queue(): void
    {
        Queue::fake();

        $this->artisan('crm:queue-probe')->assertExitCode(0);

        Queue::assertPushed(QueueProbeJob::class, function (QueueProbeJob $job): bool {
            return $job->connection === 'redis'
                && $job->queue === 'default'
                && $job->afterCommit === true
                && Str::isUuid($job->probeId);
        });
    }

    public function test_probe_job_writes_only_a_short_lived_redis_marker(): void
    {
        $probeId = 'b347a792-1f67-46f9-9301-663d4c431944';
        $connection = Mockery::mock();

        $connection->shouldReceive('setex')
            ->once()
            ->with('mini-crm:queue-probe:'.$probeId, 120, 'completed');

        Redis::shouldReceive('connection')
            ->once()
            ->with('default')
            ->andReturn($connection);

        $job = new QueueProbeJob($probeId);

        $this->assertSame(3, $job->tries);
        $this->assertSame(20, $job->timeout);
        $this->assertSame([5, 15, 30], $job->backoff());

        $job->handle();
    }

    public function test_invalid_probe_identifier_is_rejected_before_redis_lookup(): void
    {
        Redis::shouldReceive('connection')->never();

        $this->artisan('crm:queue-probe', ['--check' => 'not-a-uuid'])
            ->assertExitCode(1);
    }

    public function test_horizon_dashboard_middleware_fails_closed_outside_local(): void
    {
        // PHPUnit runs APP_ENV=testing; local-only Horizon routes must not be served.
        $this->expectException(NotFoundHttpException::class);

        (new EnsureLocalHorizonAccess)->handle(
            Request::create('/horizon', 'GET'),
            fn () => response()->noContent(),
        );
    }

    public function test_horizon_dashboard_has_local_and_web_auth_gates(): void
    {
        $this->assertSame(
            ['web', EnsureLocalHorizonAccess::class, 'auth:web'],
            config('horizon.middleware'),
        );
    }
}
