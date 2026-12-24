<?php

namespace Tests\Feature\Environment;

use Tests\TestCase;

final class TestDatabaseIsolationTest extends TestCase
{
    public function test_phpunit_uses_isolated_sqlite_in_memory_instead_of_docker_postgres(): void
    {
        // Docker's app service exports DB_CONNECTION=pgsql, DB_HOST=db.
        // PHPUnit must override the connection to avoid touching the local
        // application database and to run even if the PostgreSQL service stops.
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('session.driver'));
    }
}
