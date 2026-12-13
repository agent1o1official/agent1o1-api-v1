<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use App\Exceptions\ApiException;

/** Thrown when a service refused the credentials or the webhook while connecting an account. */
final class ChannelConnectFailed extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
