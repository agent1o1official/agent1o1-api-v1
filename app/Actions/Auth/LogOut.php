<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;

/** End the session the user is signed in with. */
final readonly class LogOut
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Revoke the current access token and its refresh token. */
    public function handle(User $user): void
    {
        $token = $user->token();

        if (! $token instanceof AccessToken) {
            return;
        }

        $tokenId = $token->oauth_access_token_id;

        Passport::token()->newQuery()->whereKey($tokenId)->update(['revoked' => true]);
        Passport::refreshToken()->newQuery()->where('access_token_id', $tokenId)->update(['revoked' => true]);

        $this->recordAuthEvent->handle(AuthEvent::LoggedOut, $user);
    }
}
