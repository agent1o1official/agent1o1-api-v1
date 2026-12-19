<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** Where a trigger's instant delivery, or a shared provider watch, is in its life. */
enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Degraded = 'degraded';
    case ReconnectNeeded = 'reconnect_needed';
    case Failed = 'failed';

    /** Determine whether events arriving for it are routed to its trigger. */
    public function receivesEvents(): bool
    {
        return in_array($this, [self::Active, self::Degraded], true);
    }
}
