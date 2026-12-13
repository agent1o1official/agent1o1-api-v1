<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** What a service can show, so senders shape messages to fit. */
final readonly class ChannelCapabilities
{
    public function __construct(
        public bool $buttons = false,
        public int $maxTextLength = 4000,
        public int $maxButtons = 3,
    ) {}
}
