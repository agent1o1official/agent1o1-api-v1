<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use App\Enums\Channels\ChannelKind;
use App\Exceptions\ApiException;

/** Thrown when a service has no driver yet. */
final class ChannelUnavailable extends ApiException
{
    public function __construct(ChannelKind $kind)
    {
        parent::__construct("{$kind->label()} isn't available yet.");
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
