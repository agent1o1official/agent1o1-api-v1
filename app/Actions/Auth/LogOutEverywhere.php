<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;

/** End every session the user has. */
final readonly class LogOutEverywhere
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Revoke all of the user's access tokens and their refresh tokens. */
    public function handle(User $user): void
    {
        $this->revokeTokens->handle($user);

        $this->recordAuthEvent->handle(AuthEvent::LoggedOutAll, $user);
    }
}
