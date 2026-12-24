<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** A file to post into a conversation. */
final readonly class OutgoingFile
{
    public function __construct(
        public string $filename,
        public ?string $mimeType,
        public string $contents,
    ) {}
}
