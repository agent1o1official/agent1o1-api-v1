<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** What a service said about an account a driver connected: its id there, its name, and the app it runs on where one account can have several. */
final readonly class ConnectedAccount
{
    public function __construct(
        public string $externalId,
        public ?string $name = null,
        public string $appKey = '',
    ) {}
}
