<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\TwoFactor\TwoFactorAuthenticator;
use Illuminate\Validation\ValidationException;

/** Finish turning on two-factor authentication. */
final readonly class ConfirmTwoFactor
{
    public function __construct(
        private TwoFactorAuthenticator $authenticator,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Check a code from the new secret, and get the recovery codes, shown only this once.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $code): array
    {
        if ($user->two_factor_secret === null) {
            throw ValidationException::withMessages(['code' => 'Two-factor authentication has not been enabled yet.']);
        }

        if (! $this->authenticator->verifyAppCode($user->two_factor_secret, $code)) {
            throw ValidationException::withMessages(['code' => 'The provided two-factor code is invalid.']);
        }

        [$plainCodes, $hashedCodes] = $this->authenticator->newRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $hashedCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->recordAuthEvent->handle(AuthEvent::TwoFactorEnabled, $user);

        return $plainCodes;
    }
}
