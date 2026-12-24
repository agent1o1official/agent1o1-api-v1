<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** Who a social provider says the person is. */
final readonly class ProviderUser
{
    public function __construct(
        public string $provider,
        public string $id,
        public string $email,
        public string $name,
        public ?string $avatar,
        public bool $emailVerified = true,
    ) {}
}
