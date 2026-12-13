<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when something needs an agent's published version and it has none yet. */
final class AgentNotPublished extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
