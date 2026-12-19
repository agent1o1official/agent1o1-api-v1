<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;

/** Change a user's profile, staging any new email until it is confirmed. */
final readonly class UpdateProfile
{
    public function __construct(
        private RequestEmailChange $requestEmailChange,
    ) {}

    /** Save the name now; a new email only moves once its mailbox confirms it. */
    public function handle(User $user, ?string $name = null, ?string $email = null): void
    {
        if ($name !== null) {
            $user->update(['name' => $name]);
        }

        if ($email !== null && User::normalizeEmail($email) !== $user->email) {
            $this->requestEmailChange->handle($user, $email);
        }
    }
}
