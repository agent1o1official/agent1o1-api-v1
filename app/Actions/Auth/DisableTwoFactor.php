<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;

/** Turn off two-factor authentication. */
final readonly class DisableTwoFactor
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /** Forget the secret and the recovery codes. */
    public function handle(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->recordAuthEvent->handle(AuthEvent::TwoFactorDisabled, $user);
    }
}
