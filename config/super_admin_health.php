<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Check Timeout
    |--------------------------------------------------------------------------
    |
    | What the super admin system page treats as healthy. A check slower than
    | this many seconds is reported as degraded.
    |
    */

    'check_timeout' => (int) env('HEALTH_CHECK_TIMEOUT', 5),

    /*
    |--------------------------------------------------------------------------
    | Scheduler
    |--------------------------------------------------------------------------
    |
    | A heartbeat older than `stale_seconds` means the scheduler has stopped.
    | A command is overdue once it is `overdue_grace_seconds` past when it
    | should have run.
    |
    */

    'scheduler' => [
        'stale_seconds' => (int) env('HEALTH_SCHEDULER_STALE_SECONDS', 180),
        'overdue_grace_seconds' => (int) env('HEALTH_SCHEDULER_OVERDUE_GRACE_SECONDS', 300),
        'keep_runs_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Queues
    |--------------------------------------------------------------------------
    |
    | The queues watched, and how many waiting jobs, failed jobs or seconds of
    | waiting make a queue degraded and then down.
    |
    */

    'queues' => [
        'names' => ['default', 'long', 'workflows-dispatch', 'workflows-execute', 'channels', 'triggers', 'broadcasts', 'ai'],
        'size_warning' => (int) env('HEALTH_QUEUE_SIZE_WARNING', 500),
        'size_critical' => (int) env('HEALTH_QUEUE_SIZE_CRITICAL', 5000),
        'failed_jobs_warning' => (int) env('HEALTH_FAILED_JOBS_WARNING', 25),
        'failed_jobs_critical' => (int) env('HEALTH_FAILED_JOBS_CRITICAL', 200),
        'wait_warning_seconds' => (int) env('HEALTH_QUEUE_WAIT_WARNING_SECONDS', 300),
        'wait_critical_seconds' => (int) env('HEALTH_QUEUE_WAIT_CRITICAL_SECONDS', 1800),
    ],

    /*
    |--------------------------------------------------------------------------
    | Disk
    |--------------------------------------------------------------------------
    |
    | Free space left on the storage disk before it is degraded and then down.
    |
    */

    'disk' => [
        'path' => storage_path(),
        'free_percent_warning' => 15,
        'free_percent_critical' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Stuck Work
    |--------------------------------------------------------------------------
    |
    | Runs and trigger events left unfinished for longer than this count as
    | stuck; `critical_count` of them makes the check critical.
    |
    */

    'stuck' => [
        'runs_after_minutes' => (int) env('HEALTH_STUCK_RUNS_MINUTES', 60),
        'trigger_events_after_minutes' => (int) env('HEALTH_STUCK_EVENTS_MINUTES', 15),
        'critical_count' => 25,
    ],

    /*
    |--------------------------------------------------------------------------
    | Snapshots
    |--------------------------------------------------------------------------
    |
    | How many days saved health snapshots are kept.
    |
    */

    'snapshots' => [
        'keep_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bulk Retry Limit
    |--------------------------------------------------------------------------
    |
    | Bulk failed-job actions never touch more than this many jobs in one
    | call.
    |
    */

    'bulk_retry_limit' => 500,

    /*
    |--------------------------------------------------------------------------
    | Redacted Payload Keys
    |--------------------------------------------------------------------------
    |
    | Payload keys whose values are replaced before a failed job is shown.
    |
    */

    'redact_keys' => ['password', 'secret', 'token', 'authorization', 'api_key', 'apikey', 'key', 'credential', 'cookie', 'signature'],

];
