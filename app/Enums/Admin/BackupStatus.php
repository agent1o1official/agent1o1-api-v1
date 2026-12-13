<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** Where a backup run is. */
enum BackupStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
