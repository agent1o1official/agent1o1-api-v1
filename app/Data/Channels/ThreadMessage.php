<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** One message already in a thread: who wrote it, as the service names them, and what it says. */
final readonly class ThreadMessage
{
    public function __construct(
        public string $author,
        public string $text,
    ) {}
}
