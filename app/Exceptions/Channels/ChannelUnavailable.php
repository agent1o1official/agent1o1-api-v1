<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use App\Enums\Channels\ChannelKind;
use App\Exceptions\ApiException;

/** Thrown when a channel isn't offered to the workspace: not open yet, or not on its plan. */
final class ChannelUnavailable extends ApiException
{
    public function __construct(ChannelKind $kind, ?string $message = null)
    {
        parent::__construct($message ?? "{$kind->label()} isn't available yet.");
    }

    /** Make the error for a channel the workspace's plan doesn't include. */
    public static function notOnPlan(ChannelKind $kind): self
    {
        return new self($kind, "{$kind->label()} isn't included in your plan. Upgrade to use it.");
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
