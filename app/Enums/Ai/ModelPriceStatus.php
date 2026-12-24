<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** How far a model price can be trusted; only a verified price is billed without warning. */
enum ModelPriceStatus: string
{
    case Demo = 'demo';
    case Unverified = 'unverified';
    case Verified = 'verified';

    /** Determine whether calls may rely on it. */
    public function isTrusted(): bool
    {
        return $this === self::Verified;
    }
}
