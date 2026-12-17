<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** What a sync did with a setup dataset. */
enum SetupSyncStatus: string
{
    case Applied = 'applied';
    case Unchanged = 'unchanged';
    case Failed = 'failed';
    case Skipped = 'skipped';
    case Pending = 'pending';
}
