<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when an agent can't be put on a channel account: it isn't published, or the account already answers to something else. */
final class DeploymentRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
