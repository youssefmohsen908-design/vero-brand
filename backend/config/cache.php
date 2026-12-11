<?php

use Illuminate\Support\Str;

return [
    'default' => env('CACHE_STORE', 'redis'),

    'stores' => [
        'array' => ['driver' => 'array', 'serialize' => false],
        'file' => ['driver' => 'file', 'path' => storage_path('framework/cache/data'), 'lock_path' => storage_path('framework/cache/data')],
        'database' => [
            'driver' => 'database',
            'connection' => env('DB_CACHE_CONNECTION'),
            'table' => env('DB_CACHE_TABLE', 'cache'),
            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
        ],
        // Disposable data (catalogue pages): lives on the "cache" connection, which Docker points at a separate Redis that evicts (allkeys-lru).
        'redis' => ['driver' => 'redis', 'connection' => env('REDIS_CACHE_CONNECTION', 'cache'), 'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default')],
        // Data that must NOT be evicted (rate-limit / login-lockout counters, scheduler locks): the "default" connection (noeviction Redis).
        'redis_state' => ['driver' => 'redis', 'connection' => 'default', 'lock_connection' => 'default'],
    ],

    // Store used by RateLimiter. Docker sets CACHE_LIMITER_STORE=redis_state so counters survive cache eviction; elsewhere it follows CACHE_STORE.
    'limiter' => env('CACHE_LIMITER_STORE', env('CACHE_STORE', 'redis')),

    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'vero'), '_') . '_cache_'),
];
