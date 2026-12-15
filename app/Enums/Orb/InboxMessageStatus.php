<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** What Orb did with an email: sorted it, left it alone, or couldn't. */
enum InboxMessageStatus: string
{
    case Sorted = 'sorted';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
