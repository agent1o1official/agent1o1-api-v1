<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\TwoFactorSetup;
use App\Models\Auth\User;
use App\Services\Auth\TwoFactor\TwoFactorAuthenticator;

/** Start turning on two-factor authentication. */
final readonly class EnableTwoFactor
{
    public function __construct(
        private TwoFactorAuthenticator $authenticator,
    ) {}

    /** Give the user a new secret; it only takes effect once a code from it is confirmed. */
    public function handle(User $user): TwoFactorSetup
    {
        $secret = $this->authenticator->newSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return new TwoFactorSetup($secret, $this->authenticator->otpauthUrl($user, $secret));
    }
}
