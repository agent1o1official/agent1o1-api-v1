<?php

declare(strict_types=1);

namespace App\Services\Auth\TwoFactor;

use App\Models\Auth\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Check authenticator app codes and recovery codes. */
final readonly class TwoFactorAuthenticator
{
    public function __construct(
        private Google2FA $google2fa,
    ) {}

    /** Make a new secret for an authenticator app. */
    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    /** Get the otpauth:// link an authenticator app scans as a QR code. */
    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config()->string('app.name'), $user->email, $secret);
    }

    /** Check a code from the authenticator app against a secret. */
    public function verifyAppCode(string $secret, string $code): bool
    {
        return $this->google2fa->verifyKey($secret, $code) !== false;
    }

    /** Check a code from the user's app, or use up one of their recovery codes. */
    public function verify(User $user, string $code): bool
    {
        if ($user->two_factor_secret === null) {
            return false;
        }

        if ($this->verifyAppCode($user->two_factor_secret, $code)) {
            // An app code stays valid for about 90 seconds, so remember it to refuse a replay.
            return Cache::add('two-factor-used:'.hash('sha256', $user->id.'|'.$code), true, now()->addMinutes(2));
        }

        return $this->useRecoveryCode($user, $code);
    }

    /**
     * Make eight recovery codes, and their hashes to store.
     *
     * @return array{list<string>, list<string>}
     */
    public function newRecoveryCodes(): array
    {
        $plainCodes = array_map(fn (): string => Str::random(10).'-'.Str::random(10), range(1, 8));

        return [$plainCodes, array_map(Hash::make(...), $plainCodes)];
    }

    /** Use up a matching recovery code. */
    private function useRecoveryCode(User $user, string $code): bool
    {
        $hashedCodes = $user->two_factor_recovery_codes ?? [];

        foreach ($hashedCodes as $index => $hashedCode) {
            if (Hash::check($code, $hashedCode)) {
                unset($hashedCodes[$index]);

                $user->forceFill(['two_factor_recovery_codes' => array_values($hashedCodes)])->save();

                return true;
            }
        }

        return false;
    }
}
