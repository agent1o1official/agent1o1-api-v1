<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** A file someone sent with a message: where the service keeps it, and what it says it is; email carries the bytes themselves. */
final readonly class ChannelFile
{
    /**
     * @param  string  $ref  the service's file id or download address
     * @param  ?string  $content  the bytes, when they came with the message
     * @param  ?string  $stored  where those bytes were put until the message is read
     */
    public function __construct(
        public string $ref,
        public string $name,
        public ?string $mimeType = null,
        public ?int $size = null,
        public ?string $content = null,
        public ?string $stored = null,
    ) {}

    /** Get it with its bytes kept in storage instead, so they don't travel through the queue. */
    public function storedAt(string $path): self
    {
        return new self($this->ref, $this->name, $this->mimeType, $this->size, stored: $path);
    }
}
