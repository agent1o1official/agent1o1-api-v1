<?php

declare(strict_types=1);

namespace App\Exceptions\Integrations;

use App\Exceptions\ApiException;

/** Thrown when an app account can't be connected, refreshed or used. */
final class ConnectorFailed extends ApiException
{
    /** Get the HTTP status: the request can't be done as asked. */
    public function status(): int
    {
        return 422;
    }
}
