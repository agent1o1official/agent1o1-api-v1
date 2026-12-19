<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\ConfirmEmailChange;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Stage a new email and send a confirmation link to it.
 *
 * The old address is alerted at once: a stolen session could otherwise move the account's password resets silently.
 */
final readonly class RequestEmailChange
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Keep the new email as pending and email it a link to confirm. */
    public function handle(User $user, string $newEmail): void
    {
        $newEmail = User::normalizeEmail($newEmail);

        $user->forceFill([
            'pending_email' => $newEmail,
            'pending_email_requested_at' => now(),
        ])->save();

        $confirmUrl = URL::temporarySignedRoute('internal.auth.confirm-email-change', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => hash('sha256', $newEmail),
        ]);

        Notification::route('mail', $newEmail)->notify(new ConfirmEmailChange($confirmUrl, $user->email));

        $this->recordAuthEvent->handle(AuthEvent::EmailChangeRequested, $user, context: ['pending_email' => $newEmail]);
    }
}
