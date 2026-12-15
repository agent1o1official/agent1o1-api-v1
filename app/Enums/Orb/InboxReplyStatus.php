<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Where a written reply is: saved as a draft in the mailbox, only suggested here, or suggested because the member had edited the draft. */
enum InboxReplyStatus: string
{
    case Drafted = 'drafted';
    case Suggested = 'suggested';
    case KeptEdits = 'kept_edits';
}
