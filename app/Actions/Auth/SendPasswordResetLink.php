<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use Illuminate\Support\Facades\Password;

/** Email a password reset link. */
final readonly class SendPasswordResetLink
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Send the link if the account exists; the caller is never told whether it does. */
    public function handle(string $email): void
    {
        $email = User::normalizeEmail($email);

        Password::sendResetLink(['email' => $email]);

        $this->recordAuthEvent->handle(
            AuthEvent::PasswordResetRequested,
            User::query()->where('email', $email)->first(),
            $email,
        );
    }
}
