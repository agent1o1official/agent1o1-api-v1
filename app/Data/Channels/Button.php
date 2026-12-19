<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** A button on an outgoing message; pressing it comes back as an inbound message with this id. */
final readonly class Button
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}
}
