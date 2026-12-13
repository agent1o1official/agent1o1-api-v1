<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Time-based one-time codes for super admins, which are mandatory: an account without confirmed two-factor only ever gets a setup token. */
final readonly class SuperAdminTwoFactor
{
    public function __construct(private Google2FA $google2fa) {}

    /**
     * Start setup with a new secret.
     *
     * @return array{secret: string, otpauth_url: string}
     */
    public function enable(SuperAdmin $admin): array
    {
        $secret = $this->google2fa->generateSecretKey();
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        return ['secret' => $secret, 'otpauth_url' => $this->google2fa->getQRCodeUrl(config()->string('app.name').' Super Admin', (string) $admin->email, $secret)];
    }

    /**
     * Confirm setup with a code, getting the recovery codes, shown once.
     *
     * @return list<string>
     *
     * @throws AdminRefused
     */
    public function confirm(SuperAdmin $admin, string $code): array
    {
        if ($admin->two_factor_secret === null || $admin->two_factor_secret === '') {
            throw new AdminRefused('Two-factor authentication has not been enabled yet.', 422);
        }

        if (! $this->google2fa->verifyKey($admin->two_factor_secret, $code)) {
            throw new AdminRefused('The provided two-factor code is invalid.', 422);
        }

        [$plain, $hashed] = $this->recoveryCodes();
        $admin->forceFill(['two_factor_recovery_codes' => $hashed, 'two_factor_confirmed_at' => now()])->save();

        return $plain;
    }

    /** Clear the secret and recovery codes, for a lost device; the caller ends the sessions. */
    public function reset(SuperAdmin $admin): void
    {
        $admin->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /** Accept an authenticator code or a single-use recovery code, for signing in. */
    public function verifyCode(SuperAdmin $admin, string $code): bool
    {
        return $this->verifyTotp($admin, $code) || $this->consumeRecoveryCode($admin, $code);
    }

    /** Accept only an authenticator code, for confirming a sensitive action without spending a recovery code. */
    public function verifyTotp(SuperAdmin $admin, string $code): bool
    {
        return $admin->hasTwoFactorEnabled() && $admin->two_factor_secret !== null && $admin->two_factor_secret !== '' && $this->google2fa->verifyKey($admin->two_factor_secret, $code) !== false;
    }

    /**
     * Replace the recovery codes, getting the new ones.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(SuperAdmin $admin): array
    {
        [$plain, $hashed] = $this->recoveryCodes();
        $admin->forceFill(['two_factor_recovery_codes' => $hashed])->save();

        return $plain;
    }

    /** Use up a recovery code, getting whether it matched one. */
    private function consumeRecoveryCode(SuperAdmin $admin, string $code): bool
    {
        $codes = $admin->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $hashed) {
            if (Hash::check($code, $hashed)) {
                unset($codes[$index]);
                $admin->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * Make eight recovery codes.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function recoveryCodes(): array
    {
        $plain = array_map(fn (): string => Str::random(10).'-'.Str::random(10), range(1, 8));

        return [$plain, array_map(Hash::make(...), $plain)];
    }
}
