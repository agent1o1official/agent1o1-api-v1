<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Whether a reply was good or not. */
enum FeedbackRating: string
{
    case Up = 'up';
    case Down = 'down';
}
