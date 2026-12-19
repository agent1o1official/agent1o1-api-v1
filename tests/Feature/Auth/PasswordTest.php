<?php

declare(strict_types=1);

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\SecurityAlert;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
});

/** Sign in and get the access token. */
function signIn(string $email = 'ada@example.com', string $password = 'Str0ng-pass!'): string
{
    return (string) test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])->json('data.tokens.access_token');
}

it('emails a reset link that opens the frontend', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    config()->set('app.frontend_url', 'https://beta.example.test');

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Ada@Example.com'])
        ->assertOk()
        ->assertJsonPath('message', 'If that email exists, a reset link has been sent.');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Reset your '.config('mail.brand.name').' password'
            && $mail->actionText === 'Choose a new password'
            && str_starts_with($mail->actionUrl, 'https://beta.example.test/reset-password?token=');
    });
});

it('answers the same for an unknown email', function (): void {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()
        ->assertJsonPath('message', 'If that email exists, a reset link has been sent.');

    Notification::assertNothingSent();
});

it('resets the password and signs out every session', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    signIn();

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => Password::createToken($user),
        'email' => 'ada@example.com',
        'password' => 'N3w-pass-word!',
        'password_confirmation' => 'N3w-pass-word!',
    ])->assertOk();

    expect(Hash::check('N3w-pass-word!', $user->fresh()?->password))->toBeTrue()
        ->and($user->tokens()->where('revoked', false)->count())->toBe(0);
    Notification::assertSentTo($user, fn (SecurityAlert $alert): bool => $alert->event === AuthEvent::PasswordReset);
});

it('refuses a wrong reset token', function (): void {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'not-the-token',
        'email' => 'ada@example.com',
        'password' => 'N3w-pass-word!',
        'password_confirmation' => 'N3w-pass-word!',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('changes the password and can sign out the other sessions', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    $current = signIn();
    signIn();

    $this->withToken($current)->postJson('/api/v1/auth/change-password', [
        'current_password' => 'Str0ng-pass!',
        'password' => 'N3w-pass-word!',
        'password_confirmation' => 'N3w-pass-word!',
        'revoke_other_sessions' => true,
    ])->assertNoContent();

    expect(Hash::check('N3w-pass-word!', $user->fresh()?->password))->toBeTrue()
        ->and($user->tokens()->where('revoked', false)->count())->toBe(1);
});

it('asks for the current password before changing it', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);

    $this->withToken(signIn())->postJson('/api/v1/auth/change-password', [
        'current_password' => 'wrong',
        'password' => 'N3w-pass-word!',
        'password_confirmation' => 'N3w-pass-word!',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
});
