<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What an abuse check decided about free or trial credits; shadow-denied was let through but recorded. */
enum ClaimDecision: string
{
    case Granted = 'granted';
    case Denied = 'denied';
    case ShadowDenied = 'shadow_denied';

    /** Determine whether the credits are given. */
    public function grantsCredits(): bool
    {
        return $this !== self::Denied;
    }
}
