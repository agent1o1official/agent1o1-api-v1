<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Laravel\Passport\Passport;

/** End every session the user has. */
final readonly class LogOutEverywhere
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Revoke all of the user's access tokens and their refresh tokens. */
    public function handle(User $user): void
    {
        $tokenIds = $user->tokens()->pluck('id');

        Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
        $user->tokens()->update(['revoked' => true]);

        $this->recordAuthEvent->handle(AuthEvent::LoggedOutAll, $user);
    }
}
