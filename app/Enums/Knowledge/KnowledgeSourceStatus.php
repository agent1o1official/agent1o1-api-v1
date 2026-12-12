<?php

declare(strict_types=1);

namespace App\Enums\Knowledge;

/** Where a knowledge source's last sync stands. */
enum KnowledgeSourceStatus: string
{
    case Pending = 'pending';
    case Syncing = 'syncing';
    case Ready = 'ready';
    case Failed = 'failed';
}
