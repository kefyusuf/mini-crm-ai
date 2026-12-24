<?php

namespace Tests\Feature\Queue;

use App\Jobs\QueueDrillJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class QueueDrillTest extends TestCase
{
    use RefreshDatabase;

    public function test_drill_command_dispatches_a_synthetic_job_to_redis_after_commit(): void
    {
        Queue::fake();

        $this->artisan('crm:queue-drill', ['scenario' => 'recover'])
            ->assertExitCode(0);

        Queue::assertPushed(QueueDrillJob::class, function (QueueDrillJob $job): bool {
            return $job->scenario === 'recover'
                && Str::isUuid($job->drillId)
                && $job->connection === 'redis'
                && $job->queue === 'default'
                && $job->afterCommit === true;
        });
    }

    public function test_drill_command_rejects_invalid_scenario_without_dispatch(): void
    {
        Queue::fake();
        Redis::shouldReceive('connection')->never();

        $this->artisan('crm:queue-drill', ['scenario' => 'unexpected'])
            ->assertExitCode(1);

        Queue::assertNothingPushed();
    }

    public function test_drill_check_rejects_invalid_uuid_before_redis_lookup(): void
    {
        Redis::shouldReceive('connection')->never();

        $this->artisan('crm:queue-drill', ['--check' => '../bad'])
            ->assertExitCode(1);
    }

    public function test_recover_scenario_throws_once_then_completes(): void
    {
        $id = '5fca0944-132f-4abd-a00c-201659c84683';
        $prefix = 'mini-crm:queue-drill:'.$id;

        $connection = Mockery::mock();
        $connection->shouldReceive('incr')->twice()
            ->with($prefix.':attempts')->andReturn(1, 2);
        $connection->shouldReceive('expire')->twice()
            ->with($prefix.':attempts', 900);
        $connection->shouldReceive('setex')->once()
            ->with($prefix.':state', 900, 'completed');

        Redis::shouldReceive('connection')->twice()
            ->with('default')->andReturn($connection);

        $job = new QueueDrillJob($id, 'recover');
        $this->assertSame(3, $job->tries);
        $this->assertSame(20, $job->timeout);
        $this->assertSame([5, 15, 30], $job->backoff());

        try {
            $job->handle();
            $this->fail('The first attempt must throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Intentional synthetic queue drill exception [drill='.$id.']',
                $exception->getMessage(),
            );
        }

        $job->handle();
    }

    public function test_fail_scenario_exhausts_three_attempts_and_marks_failed(): void
    {
        $id = '607b62e7-b4af-4e4c-95d1-017840caf3d1';
        $prefix = 'mini-crm:queue-drill:'.$id;

        $connection = Mockery::mock();
        $connection->shouldReceive('incr')->times(3)
            ->with($prefix.':attempts')->andReturn(1, 2, 3);
        $connection->shouldReceive('expire')->times(3)
            ->with($prefix.':attempts', 900);
        $connection->shouldReceive('setex')->once()
            ->with($prefix.':state', 900, 'failed');

        Redis::shouldReceive('connection')->times(4)
            ->with('default')->andReturn($connection);

        $job = new QueueDrillJob($id, 'fail');

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $job->handle();
                $this->fail('Every fail-scenario attempt must throw.');
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Intentional synthetic queue drill exception [drill='.$id.']',
                    $exception->getMessage(),
                );
            }
        }

        // Laravel invokes this callback after the queue worker exhausts tries.
        $job->failed(new RuntimeException('Synthetic failure'));
    }

    public function test_failed_job_marker_is_correlated_from_exception_not_encoded_payload(): void
    {
        $id = 'dd83e6db-aa74-4c99-908a-08a7057ea9cd';
        $prefix = 'mini-crm:queue-drill:'.$id;

        // Laravel serializes the command in a base64-encoded JSON field.
        // This payload deliberately lacks a plaintext drill UUID.
        DB::table('failed_jobs')->insert([
            'uuid' => '21ae1c20-3c7b-4dc8-8d59-7e793f776210',
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{"data":{"command":"c2VyaWFsaXplZC1jb21tYW5k"}}',
            'exception' => 'RuntimeException: Intentional synthetic queue drill exception [drill='.$id.']',
        ]);

        $redis = Mockery::mock();
        $redis->shouldReceive('get')
            ->once()->with($prefix.':state')->andReturn('failed');
        $redis->shouldReceive('get')
            ->once()->with($prefix.':attempts')->andReturn('3');

        Redis::shouldReceive('connection')
            ->once()->with('default')->andReturn($redis);

        $this->artisan('crm:queue-drill', ['--check' => $id])
            ->expectsOutput('FAILED '.$id.' ATTEMPTS=3 PERSISTED=yes')
            ->assertExitCode(0);
    }
}
