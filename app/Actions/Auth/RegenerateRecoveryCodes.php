<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\TwoFactor\TwoFactorAuthenticator;

/** Replace a user's two-factor recovery codes. */
final readonly class RegenerateRecoveryCodes
{
    public function __construct(
        private TwoFactorAuthenticator $authenticator,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Make new codes, shown only this once; the old ones stop working.
     *
     * @return list<string>
     */
    public function handle(User $user): array
    {
        [$plainCodes, $hashedCodes] = $this->authenticator->newRecoveryCodes();

        $user->forceFill(['two_factor_recovery_codes' => $hashedCodes])->save();

        $this->recordAuthEvent->handle(AuthEvent::RecoveryCodesRegenerated, $user);

        return $plainCodes;
    }
}
