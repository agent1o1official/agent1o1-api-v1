<?php

declare(strict_types=1);

namespace App\Exceptions\Orb;

use App\Exceptions\ApiException;

/** Thrown when a task can't be made or changed that way, such as Orb marking one done or a follow-up with no time. */
final class TaskChangeRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
