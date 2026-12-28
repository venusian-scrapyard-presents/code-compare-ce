<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Title
    |--------------------------------------------------------------------------
    |
    | The title the main application presents, such as its first window's
    | title when a presentation package opens one.
    |
    */

    'title' => env('APP_TITLE', env('APP_NAME', 'CodeCompare CE')),

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | The application's own version, for the application to show.
    |
    */

    'version' => env('APP_VERSION', '0.12.0'),

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | When true, the main application creates its sqlite file if missing and
    | runs pending migrations from database/migrations before startup().
    |
    */

    'use_database' => true,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit
    |--------------------------------------------------------------------------
    |
    | PHP's memory_limit, set by App\Providers\AppShellServiceProvider when the
    | application registers its providers.
    |
    */

    'runtime_memory_limit' => env('RUNTIME_MEMORY_LIMIT', '2G'),

    'presentation' => [
        'mode' => 'none'
    ]
];
