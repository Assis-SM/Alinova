<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database connections
    |--------------------------------------------------------------------------
    |
    | Mirrors config/database.php so application code never hard-codes a
    | connection name. "runtime" is the least-privilege role used by requests;
    | "platform" owns the schema and is used only by migrations, catalogue
    | writes and the bootstrap commands.
    |
    */

    'connections' => [
        'runtime' => env('ALINOVA_RUNTIME_CONNECTION', 'pgsql'),
        'platform' => env('ALINOVA_PLATFORM_CONNECTION', 'pgsql_platform'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database-side helpers
    |--------------------------------------------------------------------------
    |
    | The only place where SQL identifiers (rather than values) reach a query.
    | The schema name is validated as an identifier before it is interpolated;
    | it is not a value and therefore cannot be a bound parameter.
    |
    */

    'app_schema' => env('ALINOVA_APP_SCHEMA', 'app'),

    /*
    |--------------------------------------------------------------------------
    | Session cookie
    |--------------------------------------------------------------------------
    |
    | The token is opaque and never stored; only its SHA-256 hash reaches the
    | database. Lifetime is 8 hours (D-08).
    |
    */

    'session' => [
        'cookie' => env('ALINOVA_SESSION_COOKIE', 'alinova_session'),
        'lifetime_hours' => (int) env('ALINOVA_SESSION_LIFETIME_HOURS', 8),
        'hash_algo' => 'sha256',
    ],

];
