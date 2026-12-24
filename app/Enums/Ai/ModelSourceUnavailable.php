<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** Why a source the workspace can pick for a model can't serve it right now. */
enum ModelSourceUnavailable: string
{
    case Paused = 'paused';
    case PriceUnverified = 'price_unverified';
    case PolicyNever = 'policy_never';
    case NeedsKey = 'needs_key';
    case Gone = 'gone';

    /** Get the short explanation shown to members. */
    public function message(): string
    {
        return match ($this) {
            self::Paused => 'Temporarily unavailable.',
            self::PriceUnverified => 'Not available yet.',
            self::PolicyNever => 'Your workspace uses its own keys for this model.',
            self::NeedsKey => 'Add a key for this provider in Settings → AI Providers.',
            self::Gone => 'No longer offered.',
        };
    }
}
