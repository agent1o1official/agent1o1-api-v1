<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\LoginThrottle;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/** Set a new password from a reset link, and sign out every session. */
final readonly class ResetPassword
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private LoginThrottle $throttle,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Check the reset token and save the new password.
     *
     * @throws ValidationException
     */
    public function handle(string $email, string $token, string $password): void
    {
        $email = User::normalizeEmail($email);
        $resetUser = null;

        $status = Password::reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill(['password' => $password])->save();

                $this->revokeTokens->handle($user);

                $resetUser = $user;
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __(is_string($status) ? $status : Password::INVALID_TOKEN)]);
        }

        $this->throttle->clear($email);

        $this->recordAuthEvent->handle(AuthEvent::PasswordReset, $resetUser, $email);
    }
}
