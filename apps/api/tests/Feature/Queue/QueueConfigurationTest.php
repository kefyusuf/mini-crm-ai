<?php

namespace Tests\Feature\Queue;

use App\Http\Middleware\EnsureLocalHorizonAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class QueueConfigurationTest extends TestCase
{
    public function test_redis_jobs_wait_for_database_commit(): void
    {
        $this->assertSame('redis', config('queue.connections.redis.driver'));
        $this->assertTrue(config('queue.connections.redis.after_commit'));
        $this->assertSame(90, config('queue.connections.redis.retry_after'));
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
