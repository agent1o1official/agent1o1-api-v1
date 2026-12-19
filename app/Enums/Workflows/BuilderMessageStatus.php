<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** Where a builder reply stands; a member's own message is written completed. */
enum BuilderMessageStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /** Determine whether the reply is still being written. */
    public function isInFlight(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
