<?php

use App\Http\Middleware\EnsureLocalHorizonAccess;
use Illuminate\Support\Str;

return [
    // A local-only operations console. The app has one operator role.
    'name' => env('HORIZON_NAME', 'mini-crm-ai-ops-local'),
    'domain' => null,
    'path' => 'horizon',

    // Horizon's use option is a Redis connection name, not a queue connection.
    // The reserved name "horizon" must not be selected here.
    'use' => 'default',
    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug((string) env('APP_NAME', 'mini-crm-ai-ops'), '_').'_horizon:'
    ),

    // Enforce both local-only access and an authenticated first-party web session.
    // The Nginx port is bound to 127.0.0.1 by Compose.
    'middleware' => ['web', EnsureLocalHorizonAccess::class, 'auth:web'],

    'waits' => [
        'redis:default' => 60,
    ],

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [],
    'silenced_tags' => [],
    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],
    'fast_termination' => false,
    'memory_limit' => 64,

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => false,
            'minProcesses' => 1,
            'maxProcesses' => 1,
            'maxJobs' => 500,
            'maxTime' => 3600,
            'memory' => 128,
            'tries' => 3,
            'backoff' => [5, 15, 30],
            // Must be below Redis retry_after (90s) and above job timeout (20s).
            'timeout' => 30,
            'nice' => 0,
        ],
    ],

    // Deliberately no production supervisor configuration in a local-only stack.
    'environments' => [
        'local' => [
            'supervisor-1' => [],
        ],
    ],
];
