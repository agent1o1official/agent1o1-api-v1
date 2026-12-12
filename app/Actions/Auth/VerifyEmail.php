<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Illuminate\Auth\Events\Verified;

/** Mark a user's email as verified. */
final readonly class VerifyEmail
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Mark the email verified; an already verified email is left alone. */
    public function handle(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->markEmailAsVerified();

        $this->recordAuthEvent->handle(AuthEvent::EmailVerified, $user);

        event(new Verified($user));
    }
}
