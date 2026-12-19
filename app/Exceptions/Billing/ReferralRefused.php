<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Exceptions\ApiException;

/** Thrown when a link can't be used or a reward can't change. */
final class ReferralRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
