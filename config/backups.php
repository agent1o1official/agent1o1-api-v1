<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database backups
    |--------------------------------------------------------------------------
    |
    | Super admins run backups from the panel, and the scheduler runs one
    | nightly while enabled. Point "disk" at a bucket with Object Lock and no
    | delete permission, so a backup can't be removed from here.
    |
    */

    'enabled' => (bool) env('BACKUPS_ENABLED', false),

    'disk' => env('BACKUP_DISK', 'local'),

    'directory' => env('BACKUP_DIRECTORY', 'backups'),

    'nightly_at' => env('BACKUP_NIGHTLY_AT', '02:30'),

    'download_url_ttl_minutes' => (int) env('BACKUP_DOWNLOAD_TTL_MINUTES', 5),

    'stale_after_minutes' => (int) env('BACKUP_STALE_AFTER_MINUTES', 120),

    'timeout_seconds' => (int) env('BACKUP_TIMEOUT_SECONDS', 3600),

];
