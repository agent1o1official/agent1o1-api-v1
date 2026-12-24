<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Who changed a style: the member, Orb learning from their feedback, or the member going back to an earlier version. */
enum StyleSource: string
{
    case Member = 'member';
    case Feedback = 'feedback';
    case Restore = 'restore';
}
