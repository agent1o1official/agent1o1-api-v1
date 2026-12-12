<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** How a trigger fires; also how an event arrived, where "Run now" is manual. */
enum TriggerType: string
{
    case Webhook = 'webhook';
    case Schedule = 'schedule';
    case Polling = 'polling';
    case Manual = 'manual';

    /** Determine whether it gets a public URL token. */
    public function usesToken(): bool
    {
        return $this === self::Webhook;
    }

    /** Determine whether it reads with a connected account. */
    public function usesCredential(): bool
    {
        return $this === self::Polling;
    }
}
