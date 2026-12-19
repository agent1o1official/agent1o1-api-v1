<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use App\Exceptions\ApiException;

/** Thrown when a webhook call isn't signed by the service it claims to come from. */
final class InvalidChannelSignature extends ApiException
{
    public function __construct()
    {
        parent::__construct('Invalid signature.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 401;
    }
}
