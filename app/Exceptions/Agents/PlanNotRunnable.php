<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when a plan has nothing left to run, or was replaced. */
final class PlanNotRunnable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
