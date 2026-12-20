<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** A small label shown on a channel in the app until its date. */
enum ChannelBadge: string
{
    case New = 'new';
    case Beta = 'beta';
    case Popular = 'popular';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Beta => 'Beta',
            self::Popular => 'Popular',
        };
    }
}
