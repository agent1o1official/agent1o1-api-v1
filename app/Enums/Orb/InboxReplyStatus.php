<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Where a written reply is: saved as a draft in the mailbox, only suggested here, suggested because the member had edited the draft, or taken up in a chat with Orb. */
enum InboxReplyStatus: string
{
    case Drafted = 'drafted';
    case Suggested = 'suggested';
    case KeptEdits = 'kept_edits';
    case Accepted = 'accepted';
}
