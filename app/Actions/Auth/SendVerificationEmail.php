<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;

/** Email a link that verifies the user's address. */
final readonly class SendVerificationEmail
{
    /** Send the link, unless the email is already verified. */
    public function handle(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }
    }
}
