<?php

declare(strict_types=1);

use App\Services\Admin\System\CrashReports;

return [

    /*
    |--------------------------------------------------------------------------
    | Sentry DSN
    |--------------------------------------------------------------------------
    |
    | Unexpected errors go to Sentry, or anything that speaks its protocol
    | such as GlitchTip; leave the DSN empty to send nothing. Personal data,
    | request bodies, SQL values, log lines and outgoing addresses stay
    | here.
    |
    */

    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),

    /*
    |--------------------------------------------------------------------------
    | Release
    |--------------------------------------------------------------------------
    |
    | The release reported with each error, so errors can be tied to a deploy.
    |
    */

    'release' => env('SENTRY_RELEASE'),

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | The environment reported with each error. Defaults to the application
    | environment.
    |
    */

    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

    /*
    |--------------------------------------------------------------------------
    | Personal Data
    |--------------------------------------------------------------------------
    |
    | Never send user IPs, cookies or request bodies unless explicitly
    | enabled.
    |
    */

    'send_default_pii' => (bool) env('SENTRY_SEND_DEFAULT_PII', false),

    /*
    |--------------------------------------------------------------------------
    | Request Bodies
    |--------------------------------------------------------------------------
    |
    | Request bodies are never attached to a report.
    |
    */

    'max_request_body_size' => 'none',

    /*
    |--------------------------------------------------------------------------
    | Error Sample Rate
    |--------------------------------------------------------------------------
    |
    | The share of errors that are sent, from 0.0 to 1.0.
    |
    */

    'sample_rate' => (float) env('SENTRY_SAMPLE_RATE', 1.0),

    /*
    |--------------------------------------------------------------------------
    | Traces Sample Rate
    |--------------------------------------------------------------------------
    |
    | The share of requests that are traced; null switches tracing off.
    |
    */

    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    /*
    |--------------------------------------------------------------------------
    | Cleaning Reports
    |--------------------------------------------------------------------------
    |
    | `CrashReports::clean` takes keys, tokens and webhook addresses out of a
    | report before it leaves for the error tracker.
    |
    */

    'before_send' => CrashReports::class.'::clean',

    /*
    |--------------------------------------------------------------------------
    | Cleaning Traces
    |--------------------------------------------------------------------------
    |
    | Traces are cleaned the same way as error reports.
    |
    */

    'before_send_transaction' => CrashReports::class.'::clean',

    /*
    |--------------------------------------------------------------------------
    | Breadcrumbs
    |--------------------------------------------------------------------------
    |
    | What is recorded alongside an error to show what led up to it.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Performance Tracing
    |--------------------------------------------------------------------------
    |
    | What a traced request or job records as spans.
    |
    */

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
