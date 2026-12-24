<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
});

/** Get the code the authenticator app would show now. */
function currentCode(string $secret): string
{
    return resolve(Google2FA::class)->getCurrentOtp($secret);
}

/**
 * Turn on two-factor for a user and get their secret and recovery codes.
 *
 * @return array{string, list<string>}
 */
function turnOnTwoFactor(User $user): array
{
    Passport::actingAs($user);

    $secret = (string) test()->postJson('/api/v1/auth/2fa/enable', ['current_password' => 'Str0ng-pass!'])->json('data.secret');

    /** @var list<string> $recoveryCodes */
    $recoveryCodes = test()->postJson('/api/v1/auth/2fa/confirm', ['code' => currentCode($secret)])->json('data.recovery_codes');

    resolve('auth')->forgetGuards();

    return [$secret, $recoveryCodes];
}

it('turns on two-factor once a code from the app is confirmed', function (): void {
    $user = User::factory()->create(['password' => 'Str0ng-pass!']);
    Passport::actingAs($user);

    $setup = $this->postJson('/api/v1/auth/2fa/enable', ['current_password' => 'Str0ng-pass!'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['secret', 'otpauth_url']]);

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeFalse();

    $this->postJson('/api/v1/auth/2fa/confirm', ['code' => '000000'])->assertUnprocessable();

    $this->postJson('/api/v1/auth/2fa/confirm', ['code' => currentCode((string) $setup->json('data.secret'))])
        ->assertOk()
        ->assertJsonCount(8, 'data.recovery_codes');

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeTrue();
    $this->getJson('/api/v1/auth/2fa/recovery-codes')->assertJsonPath('data.recovery_codes_remaining', 8);
});

it('asks for the password before turning two-factor on', function (): void {
    Passport::actingAs(User::factory()->create(['password' => 'Str0ng-pass!']));

    $this->postJson('/api/v1/auth/2fa/enable', ['current_password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');
});

it('signs in through a two-factor challenge', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    [$secret] = turnOnTwoFactor($user);

    $challenge = $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])
        ->assertOk()
        ->assertJsonMissingPath('data.tokens')
        ->json('data.two_factor_challenge');

    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => currentCode($secret)])
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);

    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => currentCode($secret)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('challenge_token');
});

it('takes each recovery code once', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    [, $recoveryCodes] = turnOnTwoFactor($user);

    foreach ([200, 422] as $status) {
        $challenge = $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])->json('data.two_factor_challenge');

        $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => $recoveryCodes[0]])->assertStatus($status);
    }
});

it('burns a challenge after five wrong codes', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    [$secret] = turnOnTwoFactor($user);

    $challenge = $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])->json('data.two_factor_challenge');

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => 'wrong']);
    }

    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => currentCode($secret)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.challenge_token.0', 'This two-factor challenge has expired.');
});

it('turns two-factor off with the password', function (): void {
    $user = User::factory()->create(['password' => 'Str0ng-pass!']);
    turnOnTwoFactor($user);
    Passport::actingAs($user->fresh() ?? $user);

    $this->postJson('/api/v1/auth/2fa/disable', ['current_password' => 'Str0ng-pass!'])->assertNoContent();

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeFalse();
});
