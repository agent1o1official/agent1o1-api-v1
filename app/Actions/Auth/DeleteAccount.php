<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;

/** Delete a user's account. */
final readonly class DeleteAccount
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Revoke every token first: a live refresh token could otherwise mint new ones. */
    public function handle(User $user): void
    {
        $this->revokeTokens->handle($user);

        $this->recordAuthEvent->handle(AuthEvent::AccountDeleted, $user);

        $user->delete();
    }
}
