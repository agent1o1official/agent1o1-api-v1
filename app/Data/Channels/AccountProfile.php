<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** How a channel account presents itself to the people who write to it: the name and description of what answers there. */
final readonly class AccountProfile
{
    public function __construct(
        public string $name,
        public ?string $description = null,
    ) {}
}
