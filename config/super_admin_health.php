<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Health checks
    |--------------------------------------------------------------------------
    |
    | What the super admin system page treats as healthy. A check slower than
    | "check_timeout" seconds is reported as degraded.
    |
    */

    'check_timeout' => (int) env('HEALTH_CHECK_TIMEOUT', 5),

    'scheduler' => [
        'stale_seconds' => (int) env('HEALTH_SCHEDULER_STALE_SECONDS', 180),
        'overdue_grace_seconds' => (int) env('HEALTH_SCHEDULER_OVERDUE_GRACE_SECONDS', 300),
        'keep_runs_days' => 7,
    ],

    'queues' => [
        'names' => ['default', 'long', 'workflows-dispatch', 'workflows-execute', 'channels', 'triggers', 'broadcasts', 'ai'],
        'size_warning' => (int) env('HEALTH_QUEUE_SIZE_WARNING', 500),
        'size_critical' => (int) env('HEALTH_QUEUE_SIZE_CRITICAL', 5000),
        'failed_jobs_warning' => (int) env('HEALTH_FAILED_JOBS_WARNING', 25),
        'failed_jobs_critical' => (int) env('HEALTH_FAILED_JOBS_CRITICAL', 200),
        'wait_warning_seconds' => (int) env('HEALTH_QUEUE_WAIT_WARNING_SECONDS', 300),
        'wait_critical_seconds' => (int) env('HEALTH_QUEUE_WAIT_CRITICAL_SECONDS', 1800),
    ],

    'disk' => [
        'path' => storage_path(),
        'free_percent_warning' => 15,
        'free_percent_critical' => 5,
    ],

    'stuck' => [
        'runs_after_minutes' => (int) env('HEALTH_STUCK_RUNS_MINUTES', 60),
        'trigger_events_after_minutes' => (int) env('HEALTH_STUCK_EVENTS_MINUTES', 15),
        'critical_count' => 25,
    ],

    'snapshots' => [
        'keep_days' => 30,
    ],

    'bulk_retry_limit' => 500,

    'redact_keys' => ['password', 'secret', 'token', 'authorization', 'api_key', 'apikey', 'key', 'credential', 'cookie', 'signature'],

];
