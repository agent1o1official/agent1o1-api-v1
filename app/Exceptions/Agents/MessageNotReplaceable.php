<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when a message can't be edited or retried any more. */
final class MessageNotReplaceable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
