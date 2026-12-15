<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** What a link into the app shows when it is shared in a chat: never more than anyone in that chat may see. */
final readonly class LinkPreview
{
    public function __construct(
        public string $title,
        public string $kind,
        public ?string $description = null,
    ) {}
}
