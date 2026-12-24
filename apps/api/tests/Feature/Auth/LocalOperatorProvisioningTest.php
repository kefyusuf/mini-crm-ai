<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LocalOperatorProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_provisioning_is_refused_outside_local_docker_postgres(): void
    {
        // PHPUnit uses APP_ENV=testing and SQLite in-memory.
        // The command must refuse before asking for a password or creating a user.
        $this->artisan('crm:create-local-operator')
            ->expectsOutput('Refusing to create an operator outside local Docker PostgreSQL.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_operator_provisioning_rejects_a_short_unicode_password_by_character_count(): void
    {
        // Exercise the input path while routing even an unexpected write to
        // the existing isolated SQLite connection.
        $this->app->instance('env', 'local');
        $sqlite = DB::connection('sqlite');
        config(['database.connections.pgsql' => ['host' => 'db'] + $sqlite->getConfig()]);
        DB::connection('pgsql')->setPdo($sqlite->getPdo());
        DB::setDefaultConnection('pgsql');

        try {
            $this->artisan('crm:create-local-operator')
                ->expectsQuestion('Display name', 'Synthetic operator')
                ->expectsQuestion('Local operator email', 'operator@example.test')
                ->expectsQuestion('Choose a local-only password (at least 12 characters)', str_repeat('é', 6))
                ->expectsQuestion('Confirm password', str_repeat('é', 6))
                ->assertFailed();
        } finally {
            DB::setDefaultConnection('sqlite');
        }

        $this->assertDatabaseCount('users', 0, 'sqlite');
    }
}
