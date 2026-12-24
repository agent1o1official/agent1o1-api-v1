<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    | The Super Admin frontend's origins are added to `allowed_origins` only
    | while the panel is switched on (`config/super_admin_security.php`
    | documents the variable).
    |
    | `Retry-After` is exposed so the apps can tell people how long to wait.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter(array_map(
        trim(...),
        explode(',', implode(',', [
            (string) env('CORS_ALLOWED_ORIGINS', env('APP_FRONTEND_URL', 'http://localhost:5173')),
            env('SUPER_ADMIN_ENABLED', false) ? (string) env('SUPER_ADMIN_ALLOWED_ORIGINS', '') : '',
        ])),
    )))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 0,

    'supports_credentials' => true,

];
