<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;
use Laravel\Passport\Passport;

/** Revoke a user's access tokens and the refresh tokens that renew them. */
final readonly class RevokeTokens
{
    /** Revoke every token, or every token but the one being kept. */
    public function handle(User $user, ?string $exceptTokenId = null): void
    {
        $tokens = $user->tokens();

        if ($exceptTokenId !== null) {
            $tokens->whereKeyNot($exceptTokenId);
        }

        $tokenIds = $tokens->pluck('id');

        Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
        Passport::token()->newQuery()->whereKey($tokenIds)->update(['revoked' => true]);
    }
}
