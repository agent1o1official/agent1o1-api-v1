<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Laravel\Passport\Passport;

/** Sign one of the user's sessions out. */
final readonly class RevokeSession
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Revoke the session's access token and its refresh token; another user's session is not found. */
    public function handle(User $user, string $tokenId): void
    {
        $token = $user->tokens()->whereKey($tokenId)->firstOrFail();

        Passport::refreshToken()->newQuery()->where('access_token_id', $token->getKey())->update(['revoked' => true]);
        $token->revoke();

        $this->recordAuthEvent->handle(AuthEvent::SessionRevoked, $user, context: ['token_id' => $tokenId]);
    }
}
