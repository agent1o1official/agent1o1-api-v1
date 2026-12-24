<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminLoginEvent;
use App\Models\Admin\SuperAdminToken;
use App\Services\Admin\Auth\SuperAdminTokens;
use Database\Factories\Admin\SuperAdminFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

const ADMIN_API = '/api/super-admin/v1';

it('gives an account without two-factor a setup token that opens only setup', function (): void {
    $admin = SuperAdmin::factory()->create();

    $response = $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])
        ->assertOk()->assertJsonPath('data.setup_required', true)->assertJsonPath('data.tokens.refresh_token', null);

    $headers = ['Authorization' => 'Bearer '.$response->json('data.tokens.access_token')];
    $this->getJson(ADMIN_API.'/auth/me', $headers)->assertOk()->assertJsonPath('data.token_scope', 'setup');
    $this->getJson(ADMIN_API.'/auth/sessions', $headers)->assertForbidden();
});

it('challenges an account with two-factor, then trades a code for tokens that work and refresh', function (): void {
    $admin = superAdmin();

    $challenge = $this->postJson(ADMIN_API.'/auth/login', ['email' => strtoupper($admin->email), 'password' => SuperAdminFactory::PASSWORD])
        ->assertOk()->json('data.two_factor_challenge');

    $tokens = $this->postJson(ADMIN_API.'/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => superAdminTotp($admin)])
        ->assertOk()->assertJsonMissingPath('data.admin.two_factor_secret')->json('data.tokens');

    $this->getJson(ADMIN_API.'/auth/sessions', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertOk()->assertJsonPath('data.sessions.0.current', true);

    $this->postJson(ADMIN_API.'/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertOk();
});

it('kills the session family when a refresh token is used twice', function (): void {
    $admin = superAdmin();
    $refresh = resolve(SuperAdminTokens::class)->issue($admin)['refresh_token'];

    $next = $this->postJson(ADMIN_API.'/auth/refresh', ['refresh_token' => $refresh])->assertOk()->json('data.tokens');
    $this->postJson(ADMIN_API.'/auth/refresh', ['refresh_token' => $refresh])->assertUnauthorized();

    $this->postJson(ADMIN_API.'/auth/refresh', ['refresh_token' => $next['refresh_token']])->assertUnauthorized();
    expect(SuperAdminLoginEvent::query()->where('event', 'refresh_reuse_detected')->count())->toBe(2);
});

it('burns a challenge after too many wrong codes', function (): void {
    config(['super_admin_security.rate_limits.auth' => 100]);
    $admin = superAdmin();
    $challenge = $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])->json('data.two_factor_challenge');

    foreach (range(1, config()->integer('super_admin_auth.max_two_factor_attempts')) as $ignored) {
        $this->postJson(ADMIN_API.'/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => '000000'])->assertUnprocessable();
    }

    $this->postJson(ADMIN_API.'/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => superAdminTotp($admin)])
        ->assertUnprocessable()->assertJsonValidationErrors('challenge_token');
});

it('answers a wrong password, an unknown email and a disabled account the same way, and locks after repeated failures', function (): void {
    $admin = superAdmin();
    $disabled = superAdmin(attributes: ['disabled_at' => now()]);

    foreach ([[$admin->email, 'wrong-password'], ['nobody@example.com', 'whatever'], [$disabled->email, SuperAdminFactory::PASSWORD]] as [$email, $password]) {
        $this->postJson(ADMIN_API.'/auth/login', ['email' => $email, 'password' => $password])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    $admin->forceFill(['failed_login_count' => config()->integer('super_admin_auth.lockout.max_attempts') - 1])->save();
    $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => 'wrong-password'])->assertUnprocessable();

    $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])->assertTooManyRequests();
    $this->travel(16)->minutes();
    $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])->assertOk();
});

it('blocks a sign-in from outside the account allowlist and the global one', function (): void {
    $admin = superAdmin(attributes: ['allowed_ips' => ['10.0.0.0/8']]);

    $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])->assertForbidden();

    config(['super_admin_security.allowed_ips' => ['10.0.0.1']]);
    $this->postJson(ADMIN_API.'/auth/login', ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD])->assertForbidden();
});

it('lets an expired password reach only the password change, which signs other sessions out', function (): void {
    $admin = superAdmin(attributes: ['password_changed_at' => null]);
    $other = superAdminHeaders($admin);
    $headers = superAdminHeaders($admin);

    $this->getJson(ADMIN_API.'/auth/sessions', $headers)->assertForbidden();

    $this->postJson(ADMIN_API.'/auth/change-password', ['current_password' => SuperAdminFactory::PASSWORD, 'password' => 'a-much-better-passphrase-9', 'password_confirmation' => 'a-much-better-passphrase-9'], $headers)->assertOk();

    $this->app['auth']->forgetGuards();
    $this->getJson(ADMIN_API.'/auth/sessions', $headers)->assertOk();
    $this->app['auth']->forgetGuards();
    $this->getJson(ADMIN_API.'/auth/me', $other)->assertUnauthorized();
});

it('sets up two-factor: enable, confirm with a code, and every session ends', function (): void {
    $admin = SuperAdmin::factory()->create();
    $headers = superAdminHeaders($admin, SuperAdminToken::SCOPE_SETUP);

    $secret = $this->postJson(ADMIN_API.'/auth/2fa/enable', [], $headers)->assertOk()->json('data.secret');
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson(ADMIN_API.'/auth/2fa/confirm', ['code' => $code], $headers)->assertOk()->assertJsonCount(8, 'data.recovery_codes');

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and(SuperAdminToken::query()->whereNull('revoked_at')->count())->toBe(0);
});

it('rejects the user api token and anything while the panel is off', function (): void {
    $this->getJson(ADMIN_API.'/auth/me', ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();

    $admin = superAdmin(SuperAdminRole::Viewer);
    $headers = superAdminHeaders($admin);
    config(['super_admin.enabled' => false]);

    $this->getJson(ADMIN_API.'/auth/me', $headers)->assertUnauthorized();
});

it('locks the account after wrong codes spread over several challenges', function (): void {
    config(['super_admin_security.rate_limits.auth' => 100]);
    $admin = superAdmin();
    $login = ['email' => $admin->email, 'password' => SuperAdminFactory::PASSWORD];

    foreach (range(1, config()->integer('super_admin_auth.lockout.max_attempts')) as $ignored) {
        $challenge = $this->postJson(ADMIN_API.'/auth/login', $login)->assertOk()->json('data.two_factor_challenge');
        $this->postJson(ADMIN_API.'/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => '000000'])->assertUnprocessable();
    }

    $this->postJson(ADMIN_API.'/auth/login', $login)->assertTooManyRequests();
});
