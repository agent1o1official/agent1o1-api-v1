<?php

declare(strict_types=1);

use App\Services\Admin\System\CrashReports;

/*
|--------------------------------------------------------------------------
| Crash reports
|--------------------------------------------------------------------------
|
| Unexpected errors go to Sentry, or anything that speaks its protocol such
| as GlitchTip; leave the DSN empty to send nothing. Personal data, request
| bodies, SQL values, log lines and outgoing addresses stay here, and
| CrashReports removes keys and webhook tokens from what is sent.
|
*/

return [

    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),

    'release' => env('SENTRY_RELEASE'),

    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

    'send_default_pii' => (bool) env('SENTRY_SEND_DEFAULT_PII', false),

    'max_request_body_size' => 'none',

    'sample_rate' => (float) env('SENTRY_SAMPLE_RATE', 1.0),

    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    'before_send' => CrashReports::class.'::clean',

    'before_send_transaction' => CrashReports::class.'::clean',

    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => true,
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => false,
        'notifications' => false,
    ],

    'tracing' => [
        'queue_job_transactions' => (bool) env('SENTRY_TRACE_QUEUE_ENABLED', false),
        'queue_jobs' => true,
        'sql_queries' => true,
        'sql_bindings' => false,
        'sql_origin' => true,
        'views' => true,
        'http_client_requests' => false,
        'default_integrations' => true,
    ],

];
