<?php

declare(strict_types=1);

namespace App\Exceptions\Orb;

use App\Exceptions\ApiException;

/** Thrown when there is no mailbox of the member's own to sort. */
final class InboxUnavailable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
