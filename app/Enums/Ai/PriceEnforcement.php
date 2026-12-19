<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** What a call on the platform's key does when its model's price isn't verified. */
enum PriceEnforcement: string
{
    case Off = 'off';
    case Warn = 'warn';
    case Enforce = 'enforce';

    /** Get the mode set in config('ai.pricing.price_enforcement'). */
    public static function current(): self
    {
        return self::tryFrom(config()->string('ai.pricing.price_enforcement', 'warn')) ?? self::Warn;
    }
}
