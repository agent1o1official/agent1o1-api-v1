<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database Backups
    |--------------------------------------------------------------------------
    |
    | Super admins run backups from the panel, and the scheduler runs one
    | nightly at `nightly_at` while this is on, and hourly too with `hourly`.
    |
    */

    'enabled' => (bool) env('BACKUPS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Disk
    |--------------------------------------------------------------------------
    |
    | Where backups are written. Point it at a bucket with Object Lock and no
    | delete permission, so a backup can't be removed from here.
    |
    */

    'disk' => env('BACKUP_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Directory
    |--------------------------------------------------------------------------
    |
    | The folder on the disk that backups are written to.
    |
    */

    'directory' => env('BACKUP_DIRECTORY', 'backups'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Password
    |--------------------------------------------------------------------------
    |
    | With a password, each backup is encrypted before it leaves the server.
    | Keep the password somewhere else too: without it a backup can't be read.
    | To open one:
    |
    |   openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 \
    |     -in backup.sql.gz.enc -out backup.sql.gz
    |
    */

    'password' => env('BACKUP_ARCHIVE_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Nightly Backup
    |--------------------------------------------------------------------------
    |
    | When the nightly backup runs (HH:MM, server time).
    |
    */

    'nightly_at' => env('BACKUP_NIGHTLY_AT', '02:30'),

    /*
    |--------------------------------------------------------------------------
    | Hourly Backups
    |--------------------------------------------------------------------------
    |
    | An optional extra backup every hour, on top of the nightly one, so at
    | most an hour of data can be lost. Off by default.
    |
    */

    'hourly' => (bool) env('BACKUP_HOURLY', false),

    /*
    |--------------------------------------------------------------------------
    | Download Links
    |--------------------------------------------------------------------------
    |
    | How many minutes a backup's download link works.
    |
    */

    'download_url_ttl_minutes' => (int) env('BACKUP_DOWNLOAD_TTL_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Stale Runs
    |--------------------------------------------------------------------------
    |
    | A backup still running after this long is treated as dead and marked
    | failed.
    |
    */

    'stale_after_minutes' => (int) env('BACKUP_STALE_AFTER_MINUTES', 120),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | The longest one backup may take, in seconds.
    |
    */

    'timeout_seconds' => (int) env('BACKUP_TIMEOUT_SECONDS', 3600),

];
