<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** What came of a piece of feedback: still being read, turned into a lasting style change, or just kept. */
enum FeedbackStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Kept = 'kept';
}
