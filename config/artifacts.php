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

];
