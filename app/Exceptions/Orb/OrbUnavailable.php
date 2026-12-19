<?php

declare(strict_types=1);

namespace App\Exceptions\Orb;

use App\Exceptions\ApiException;

/** Thrown when a member can't talk to Orb in a workspace, or names a topic that isn't theirs. */
final class OrbUnavailable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 403;
    }
}
