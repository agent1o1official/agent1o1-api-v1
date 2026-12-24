<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Models\Auth\User;

/** A user who has just signed in, with their new tokens. */
final readonly class SignedIn
{
    public function __construct(
        public User $user,
        public IssuedTokens $tokens,
    ) {}
}
