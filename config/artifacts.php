<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Storage Disk
    |--------------------------------------------------------------------------
    |
    | Where artifact files are stored: both files agents export and files
    | members upload. Point this at an S3-compatible disk in production.
    |
    */

    'disk' => env('ARTIFACTS_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Upload Limit
    |--------------------------------------------------------------------------
    |
    | The largest file a member may upload as an artifact, in kilobytes.
    |
    */

    'max_upload_kilobytes' => (int) env('ARTIFACTS_MAX_UPLOAD_KILOBYTES', 25600),

    /*
    |--------------------------------------------------------------------------
    | Preview Links
    |--------------------------------------------------------------------------
    |
    | How many minutes an artifact's signed preview link works.
    |
    */

    'preview_minutes' => 10,

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | How many days deleted work, and the files of deleted workspaces and
    | disconnected channels, are kept before `artifacts:prune` removes them
    | for good. Off at 0. Only turn it on where the disk's `artifacts/` and
    | `channel-inbox/` folders belong to this database alone, as files it
    | knows nothing of are removed. Preview with `artifacts:prune --dry-run`.
    |
    */

    'retention_days' => (int) env('ARTIFACTS_RETENTION_DAYS', 0),

];
