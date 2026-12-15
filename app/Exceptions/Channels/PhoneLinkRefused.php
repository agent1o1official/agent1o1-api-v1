<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use App\Exceptions\ApiException;

/** Thrown when a mobile number can't be linked: a bad number or code, too many tries, or someone else's. */
final class PhoneLinkRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
