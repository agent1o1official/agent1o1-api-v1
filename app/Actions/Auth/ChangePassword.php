<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\AccessToken;

/** Change a signed-in user's password. */
final readonly class ChangePassword
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Check the current password, save the new one, and optionally sign out every other session.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $currentPassword, string $newPassword, bool $revokeOtherSessions = false): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        // A change of email asked for under the old password must not outlive it.
        $user->forceFill([
            'password' => $newPassword,
            'pending_email' => null,
            'pending_email_requested_at' => null,
        ])->save();

        if ($revokeOtherSessions) {
            $token = $user->token();

            $this->revokeTokens->handle($user, $token instanceof AccessToken ? $token->oauth_access_token_id : null);
        }

        $this->recordAuthEvent->handle(AuthEvent::PasswordChanged, $user, context: [
            'revoked_other_sessions' => $revokeOtherSessions,
        ]);
    }
}
