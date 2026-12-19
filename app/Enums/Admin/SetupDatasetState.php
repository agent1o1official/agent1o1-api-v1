<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** Where a setup dataset stands against the code, as setup:catalog:status reports. */
enum SetupDatasetState: string
{
    case InSync = 'in sync';
    case OutOfDate = 'out of date';
    case NeverSynced = 'never synced';
    case Incomplete = 'incomplete';
    case Failed = 'failed';

    /** Determine whether a sync would do something. */
    public function needsSync(): bool
    {
        return $this !== self::InSync;
    }
}
