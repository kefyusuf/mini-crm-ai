<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to boot database-aware feature tests against the Compose PostgreSQL
     * development database. RefreshDatabase runs later in the Laravel test setup.
     *
     * Docker exports DB_CONNECTION=pgsql in $_SERVER. PHPUnit's <env> entries
     * alone may not override those values, so phpunit.xml forces <server> too.
     * This check is a second, fail-closed guard (including cached config cases).
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $config = $app['config'];

        if ($app->configurationIsCached()
            || ! $app->environment('testing')
            || $config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.driver') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
            || filled($config->get('database.connections.sqlite.url'))
            || $config->get('session.driver') !== 'array'
            || $config->get('cache.default') !== 'array') {
            throw new RuntimeException(
                '[TEST SAFETY] Refusing unsafe Laravel test configuration. '
                .'Expected uncached APP_ENV=testing, DB_CONNECTION=sqlite, '
                .'DB_DATABASE=:memory:, empty DB_URL, array session/cache. '
                .'Run "docker compose exec app php artisan config:clear", '
                .'then rerun ONLY TestDatabaseIsolationTest before the full suite.'
            );
        }

        return $app;
    }
}
