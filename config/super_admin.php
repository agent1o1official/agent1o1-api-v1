<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Master Switch
    |--------------------------------------------------------------------------
    |
    | The one and only on/off switch for the whole Super Admin panel. Off (the
    | default), no Super Admin route is registered, the `super-admin` guard
    | rejects every token, and every `super-admin:*` command refuses to run.
    | The tables stay, so switching it back on loses nothing.
    |
    | Always read through `config()`, never `env()` in code, so it keeps
    | working under `config:cache`.
    |
    */

    'enabled' => (bool) env('SUPER_ADMIN_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | URL Prefix
    |--------------------------------------------------------------------------
    |
    | Super Admin routes are registered under `/api/{prefix}`.
    |
    */

    'prefix' => 'super-admin/v1',

    /*
    |--------------------------------------------------------------------------
    | Host
    |--------------------------------------------------------------------------
    |
    | Setting a host serves the Super Admin routes only on that domain, such
    | as an admin-only deployment hostname. Leave it empty to answer on every
    | host the application is reachable on.
    |
    */

    'host' => env('SUPER_ADMIN_HOST'),

    /*
    |--------------------------------------------------------------------------
    | Operations Digest Time
    |--------------------------------------------------------------------------
    |
    | When, each day in UTC, the operations digest goes to the panel's admins.
    |
    */

    'operations_digest_at' => env('OPERATIONS_DIGEST_AT', '08:00'),

];
