<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** The access and refresh tokens Passport issued for one sign-in. */
final readonly class IssuedTokens
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public int $expiresIn,
        public string $tokenType,
    ) {}
}
