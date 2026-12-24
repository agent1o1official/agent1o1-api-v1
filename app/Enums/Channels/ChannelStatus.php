<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** Whether a messaging channel is offered: to everyone, only to beta workspaces, in maintenance, announced, or switched off. */
enum ChannelStatus: string
{
    case Enabled = 'enabled';
    case Beta = 'beta';
    case Maintenance = 'maintenance';
    case ComingSoon = 'coming_soon';
    case Disabled = 'disabled';

    /** Determine whether new accounts may be connected on it, for a workspace in or out of its beta. */
    public function allowsConnecting(bool $inBeta): bool
    {
        return match ($this) {
            self::Enabled, self::Maintenance => true,
            self::Beta => $inBeta,
            self::ComingSoon, self::Disabled => false,
        };
    }
}
