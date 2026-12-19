<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** What a service said about an account a driver connected: its id there and its name. */
final readonly class ConnectedAccount
{
    public function __construct(
        public string $externalId,
        public ?string $name = null,
    ) {}
}
