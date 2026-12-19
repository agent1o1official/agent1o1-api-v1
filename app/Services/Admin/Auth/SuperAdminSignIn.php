<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Enums\Admin\SuperAdminAuthEvent;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminToken;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * How a super admin signs in and looks after their own account.
 *
 * Sign-in has two steps: the password gives a short-lived two-factor challenge
 * (or, with no two-factor set up yet, a setup token that only opens password
 * change and two-factor setup); the challenge plus a code gives the real
 * tokens. Every failure on the way in says the same thing, so the endpoint
 * never tells which accounts exist.
 *
 * @phpstan-import-type Issued from SuperAdminTokens
 */
final readonly class SuperAdminSignIn
{
    public function __construct(
        private SuperAdminTokens $tokens,
        private SuperAdminTwoFactor $twoFactor,
        private SuperAdminLoginThrottle $throttle,
        private SuperAdminLoginEvents $events,
        private SuperAdminIpPolicy $ips,
        private SecurityAlerter $alerter,
    ) {}

    /**
     * Check the password.
     *
     * @return array{stage: 'two_factor_challenge', challenge_token: string}|array{stage: 'setup_required', admin: SuperAdmin, tokens: Issued}
     *
     * @throws AdminRefused
     * @throws ValidationException
     */
    public function login(string $email, string $password, ?string $ip): array
    {
        $email = Str::lower(trim($email));
        $admin = SuperAdmin::query()->where('email', $email)->first();

        if ($admin instanceof SuperAdmin) {
            $this->throttle->assertNotLocked($admin);
        }

        $matches = Hash::check($password, $admin->password ?? Hash::make(Str::random(32)));

        if (! $admin instanceof SuperAdmin || $admin->isDisabled() || ! $matches) {
            $this->failLogin($admin, $email, $ip);
        }

        if (! $this->ips->allowsAccount($admin, $ip)) {
            $this->events->record(SuperAdminAuthEvent::IpBlocked, $admin, context: ['stage' => 'login']);
            $this->alerter->raise('ip_blocked', 'A Super Admin sign-in was blocked by the IP allowlist.', ['super_admin_id' => $admin->id, 'ip' => $ip]);

            throw new AdminRefused('This account cannot sign in from this location.');
        }

        $this->throttle->clear($admin);

        if ($admin->hasTwoFactorEnabled()) {
            return ['stage' => 'two_factor_challenge', 'challenge_token' => $this->challenge($admin)];
        }

        $this->events->record(SuperAdminAuthEvent::LoginSucceeded, $admin, context: ['stage' => 'setup']);

        return ['stage' => 'setup_required', 'admin' => $admin, 'tokens' => $this->tokens->issue($admin, SuperAdminToken::SCOPE_SETUP)];
    }

    /**
     * Trade the challenge and a code for the real tokens.
     *
     * @return array{admin: SuperAdmin, tokens: Issued}
     *
     * @throws ValidationException
     */
    public function completeChallenge(string $challengeToken, string $code, ?string $ip): array
    {
        $challenge = Cast::array(Cache::get($this->challengeKey($challengeToken)));
        $admin = $challenge === [] ? null : SuperAdmin::query()->find(Cast::string($challenge['admin_id'] ?? ''));

        if (! $admin instanceof SuperAdmin || $admin->isDisabled()) {
            Cache::forget($this->challengeKey($challengeToken));

            throw ValidationException::withMessages(['challenge_token' => 'This two-factor challenge has expired.']);
        }

        if (! $this->twoFactor->verifyCode($admin, $code)) {
            $this->failChallenge($challengeToken, $challenge, $admin);

            throw ValidationException::withMessages(['code' => 'The provided two-factor code is invalid.']);
        }

        Cache::forget($this->challengeKey($challengeToken));
        $previousIp = $admin->last_login_ip;
        $admin->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();
        $this->events->record(SuperAdminAuthEvent::LoginSucceeded, $admin, context: ['stage' => 'full']);

        if ($previousIp !== null && $previousIp !== $ip) {
            $this->alerter->raise('login_new_ip', 'A super admin signed in from a new address.', ['super_admin_id' => $admin->id, 'email' => $admin->email, 'previous_ip' => $previousIp, 'ip' => $ip]);
        }

        return ['admin' => $admin, 'tokens' => $this->tokens->issue($admin)];
    }

    /**
     * Refresh a session, from an address the account allows.
     *
     * @return array{admin: SuperAdmin, tokens: Issued}
     *
     * @throws AdminRefused
     */
    public function refresh(string $refreshToken, ?string $ip): array
    {
        $result = $this->tokens->refresh($refreshToken);

        if (! $this->ips->allowsAccount($result['admin'], $ip)) {
            $this->tokens->revokeFamily($result['tokens']['token']->family_id);
            $this->events->record(SuperAdminAuthEvent::IpBlocked, $result['admin'], context: ['stage' => 'refresh']);

            throw new AdminRefused('This account cannot sign in from this location.');
        }

        $this->events->record(SuperAdminAuthEvent::TokenRefreshed, $result['admin']);

        return $result;
    }

    /** End the current session. */
    public function logout(SuperAdmin $admin, SuperAdminToken $current): void
    {
        $this->tokens->revokeFamily($current->family_id);
        $this->events->record(SuperAdminAuthEvent::LoggedOut, $admin);
    }

    /** End every session of the account. */
    public function logoutAll(SuperAdmin $admin): void
    {
        $this->tokens->revokeAllFor($admin);
        $this->events->record(SuperAdminAuthEvent::LoggedOutAll, $admin);
    }

    /** End one of the account's own sessions. */
    public function revokeSession(SuperAdmin $admin, string $tokenId): void
    {
        $token = $admin->tokens()->whereKey($tokenId)->firstOrFail();
        $this->tokens->revokeFamily($token->family_id);
        $this->events->record(SuperAdminAuthEvent::SessionRevoked, $admin, context: ['token_id' => $tokenId]);
    }

    /**
     * Change the password and sign every other session out; this one keeps working.
     *
     * @throws ValidationException
     */
    public function changePassword(SuperAdmin $admin, SuperAdminToken $current, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, (string) $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $admin->forceFill(['password' => $newPassword, 'password_changed_at' => now()])->save();
        $this->tokens->revokeAllFor($admin, exceptFamilyId: $current->family_id);
        $this->events->record(SuperAdminAuthEvent::PasswordChanged, $admin);
    }

    /**
     * Start two-factor setup.
     *
     * @return array{secret: string, otpauth_url: string}
     */
    public function enableTwoFactor(SuperAdmin $admin): array
    {
        $setup = $this->twoFactor->enable($admin);
        $this->events->record(SuperAdminAuthEvent::TwoFactorEnabled, $admin);

        return $setup;
    }

    /**
     * Confirm two-factor setup and end every session, so the next sign-in uses a code; get the recovery codes, shown once.
     *
     * @return list<string>
     *
     * @throws AdminRefused
     */
    public function confirmTwoFactor(SuperAdmin $admin, string $code): array
    {
        $codes = $this->twoFactor->confirm($admin, $code);
        $this->tokens->revokeAllFor($admin);
        $this->events->record(SuperAdminAuthEvent::TwoFactorConfirmed, $admin);

        return $codes;
    }

    /**
     * Replace the recovery codes.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(SuperAdmin $admin): array
    {
        $codes = $this->twoFactor->regenerateRecoveryCodes($admin);
        $this->events->record(SuperAdminAuthEvent::RecoveryCodesRegenerated, $admin);

        return $codes;
    }

    /**
     * Count a failed sign-in, locking and alerting when it locks, and answer as for any failure.
     *
     * @throws ValidationException
     */
    private function failLogin(?SuperAdmin $admin, string $email, ?string $ip): never
    {
        $lockedFor = $this->throttle->recordFailure($admin);
        $this->events->record(SuperAdminAuthEvent::LoginFailed, $admin, $email);

        if ($lockedFor !== null) {
            $this->events->record(SuperAdminAuthEvent::LockedOut, $admin, context: ['locked_for_seconds' => $lockedFor]);
            $this->alerter->raise('locked_out', 'A super admin account was locked after repeated failed sign-ins.', ['super_admin_id' => $admin?->id, 'locked_for_seconds' => $lockedFor, 'ip' => $ip]);
        }

        throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
    }

    /**
     * Count a wrong code, ending the challenge after too many.
     *
     * @param  array<string, mixed>  $challenge
     *
     * @throws ValidationException
     */
    private function failChallenge(string $challengeToken, array $challenge, SuperAdmin $admin): void
    {
        $attempts = Cast::int($challenge['attempts'] ?? 0) + 1;
        $this->events->record(SuperAdminAuthEvent::TwoFactorFailed, $admin, context: ['attempts' => $attempts]);

        if ($attempts >= config()->integer('super_admin_auth.max_two_factor_attempts')) {
            Cache::forget($this->challengeKey($challengeToken));

            throw ValidationException::withMessages(['challenge_token' => 'Too many incorrect codes. Sign in again to start a new challenge.']);
        }

        Cache::put($this->challengeKey($challengeToken), [...$challenge, 'attempts' => $attempts], now()->setTimestamp(Cast::int($challenge['expires_at'] ?? 0)));
    }

    /** Start a two-factor challenge, getting its token. */
    private function challenge(SuperAdmin $admin): string
    {
        $token = Str::random(64);
        $expiresAt = now()->addMinutes(config()->integer('super_admin_auth.challenge_minutes'));
        Cache::put($this->challengeKey($token), ['admin_id' => $admin->id, 'attempts' => 0, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        return $token;
    }

    /** Get the cache key a challenge is kept under. */
    private function challengeKey(string $token): string
    {
        return 'super-admin-2fa-challenge:'.hash('sha256', $token);
    }
}
