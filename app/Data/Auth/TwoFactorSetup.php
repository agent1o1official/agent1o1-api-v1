<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** What an authenticator app needs to add the account. */
final readonly class TwoFactorSetup
{
    public function __construct(
        public string $secret,
        public string $otpauthUrl,
    ) {}
}
