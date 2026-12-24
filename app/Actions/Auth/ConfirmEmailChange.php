<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\Caller;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\SecurityAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** Move the account to its confirmed new email, and sign out every session. */
final readonly class ConfirmEmailChange
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Apply the pending email the link was made for.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $hash): void
    {
        $newEmail = $user->pending_email;

        if ($newEmail === null || ! hash_equals(hash('sha256', $newEmail), $hash)) {
            throw ValidationException::withMessages(['email' => 'This confirmation link no longer matches the requested address.']);
        }

        if (User::query()->where('email', $newEmail)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['email' => 'That email address has since been taken by another account.']);
        }

        $previousEmail = $user->email;

        $user->forceFill([
            'email' => $newEmail,
            'email_verified_at' => now(),
            'pending_email' => null,
            'pending_email_requested_at' => null,
        ])->save();

        $this->revokeTokens->handle($user);

        $caller = Caller::current();

        Notification::route('mail', $previousEmail)->notify(new SecurityAlert(AuthEvent::EmailChanged, $caller->ipAddress, $caller->userAgent));

        $this->recordAuthEvent->handle(AuthEvent::EmailChanged, $user, context: [
            'previous_email' => $previousEmail,
            'new_email' => $newEmail,
        ]);
    }
}
