<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Enums\Admin\SuperAdminAuthEvent;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminToken;
use App\Services\Admin\Alerts\SecurityAlerter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Issue, check, rotate and revoke super admin tokens: random strings stored only as SHA-256 hashes.
 *
 * A refresh rotates both tokens inside one family; a refresh token that was
 * already used or revoked kills its whole family and raises an alert, since
 * only a copied token can arrive twice.
 *
 * @phpstan-type Issued array{token: SuperAdminToken, access_token: string, refresh_token: ?string, expires_in: int, token_type: string}
 */
final readonly class SuperAdminTokens
{
    private const int TOUCH_INTERVAL_MINUTES = 5;

    public function __construct(
        private SuperAdminLoginEvents $events,
        private SecurityAlerter $alerter,
    ) {}

    /**
     * Issue a token pair; a setup token has no refresh token and a short life.
     *
     * @return Issued
     */
    public function issue(SuperAdmin $admin, string $scope = SuperAdminToken::SCOPE_FULL, ?string $familyId = null, ?CarbonImmutable $absoluteExpiresAt = null): array
    {
        $setup = $scope === SuperAdminToken::SCOPE_SETUP;
        $access = Str::random(64);
        $refresh = $setup ? null : Str::random(64);
        $absoluteExpiresAt ??= now()->addDays(config()->integer('super_admin_auth.session_absolute_days'));
        $minutes = $setup ? config()->integer('super_admin_auth.setup_token_minutes') : config()->integer('super_admin_auth.access_token_minutes');
        $refreshExpiresAt = $setup ? null : now()->addDays(config()->integer('super_admin_auth.refresh_token_days'));

        if ($refreshExpiresAt !== null && $refreshExpiresAt->gt($absoluteExpiresAt)) {
            $refreshExpiresAt = $absoluteExpiresAt;
        }

        $request = request();
        $token = SuperAdminToken::query()->create([
            'super_admin_id' => $admin->id,
            'family_id' => $familyId ?? (string) Str::uuid7(),
            'scope' => $scope,
            'access_token_hash' => hash('sha256', $access),
            'refresh_token_hash' => $refresh === null ? null : hash('sha256', $refresh),
            'access_expires_at' => now()->addMinutes($minutes),
            'refresh_expires_at' => $refreshExpiresAt,
            'absolute_expires_at' => $absoluteExpiresAt,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'last_used_at' => now(),
        ]);

        return ['token' => $token, 'access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => $minutes * 60, 'token_type' => 'Bearer'];
    }

    /** Find the super admin behind a request's bearer token, keeping the token on the request; the guard calls this. */
    public function authenticate(Request $request): ?SuperAdmin
    {
        $plain = $request->bearerToken();

        if (! config()->boolean('super_admin.enabled') || $plain === null || $plain === '') {
            return null;
        }

        $token = SuperAdminToken::query()->with('admin')->where('access_token_hash', hash('sha256', $plain))->first();
        $admin = $token?->admin;

        if (! $token instanceof SuperAdminToken || $token->isRevoked() || $token->accessExpired() || ! $admin instanceof SuperAdmin || $admin->isDisabled()) {
            return null;
        }

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(self::TOUCH_INTERVAL_MINUTES))) {
            $token->forceFill(['last_used_at' => now(), 'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 500, '')])->save();
        }

        $request->attributes->set('super_admin_token', $token);

        return $admin;
    }

    /**
     * Trade a refresh token for a fresh pair in the same family.
     *
     * @return array{admin: SuperAdmin, tokens: Issued}
     *
     * @throws AdminRefused
     */
    public function refresh(string $plainRefreshToken): array
    {
        $token = SuperAdminToken::query()->with('admin')->where('refresh_token_hash', hash('sha256', $plainRefreshToken))->first();

        if (! $token instanceof SuperAdminToken) {
            throw $this->invalid();
        }

        if ($token->isRevoked()) {
            $this->revokeFamily($token->family_id);
            $this->events->record(SuperAdminAuthEvent::RefreshReuseDetected, $token->admin, context: ['family_id' => $token->family_id]);
            $this->alerter->raise('refresh_reuse_detected', 'A Super Admin refresh token was used twice; its session was revoked.', ['super_admin_id' => $token->super_admin_id, 'ip' => request()->ip()]);

            throw $this->invalid();
        }

        $admin = $token->admin;

        if (! $token->isFull() || $token->refreshExpired() || ! $admin instanceof SuperAdmin || $admin->isDisabled()) {
            throw $this->invalid();
        }

        // Only the request that revokes the token gets a new pair, so two at once can't fork the session.
        if (SuperAdminToken::query()->whereKey($token->id)->whereNull('revoked_at')->update(['revoked_at' => now()]) === 0) {
            throw $this->invalid();
        }

        return ['admin' => $admin, 'tokens' => $this->issue($admin, SuperAdminToken::SCOPE_FULL, $token->family_id, $token->absolute_expires_at)];
    }

    /** End one session family. */
    public function revokeFamily(string $familyId): void
    {
        SuperAdminToken::query()->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** End every live session of an account, sparing one family when given. */
    public function revokeAllFor(SuperAdmin $admin, ?string $exceptFamilyId = null): void
    {
        SuperAdminToken::query()->where('super_admin_id', $admin->id)->whereNull('revoked_at')
            ->when($exceptFamilyId !== null, fn (Builder $query): Builder => $query->where('family_id', '!=', $exceptFamilyId))
            ->update(['revoked_at' => now()]);
    }

    /** End every live session of every super admin, for an emergency, getting how many ended. */
    public function revokeEverything(): int
    {
        return SuperAdminToken::query()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Take away refreshing from every session, so the admin signs in again within one access lifetime. */
    public function revokeRefreshTokensFor(SuperAdmin $admin): void
    {
        SuperAdminToken::query()->where('super_admin_id', $admin->id)->whereNull('revoked_at')->whereNotNull('refresh_token_hash')->update(['refresh_expires_at' => now()]);
    }

    /** Get the error for a bad refresh token. */
    private function invalid(): AdminRefused
    {
        return new AdminRefused('This refresh token is invalid or has expired.', 401);
    }
}
