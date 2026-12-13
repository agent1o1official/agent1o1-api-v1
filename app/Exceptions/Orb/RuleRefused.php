<?php

declare(strict_types=1);

namespace App\Exceptions\Orb;

use App\Exceptions\ApiException;

/** Thrown when a rule would let Orb do something rules never cover. */
final class RuleRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
