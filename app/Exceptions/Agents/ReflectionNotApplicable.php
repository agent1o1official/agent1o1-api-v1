<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when a reflection was already decided, or its change can't be made here. */
final class ReflectionNotApplicable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
