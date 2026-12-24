<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** A sign-in that is waiting for a two-factor code. */
final readonly class TwoFactorChallenge
{
    public function __construct(
        public string $token,
    ) {}
}
