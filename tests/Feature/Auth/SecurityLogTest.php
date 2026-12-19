<?php

declare(strict_types=1);

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\SecurityAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
});

it('alerts the owner only the first time a device signs in', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    $credentials = ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'];

    $this->postJson('/api/v1/auth/login', $credentials)->assertOk();
    $this->postJson('/api/v1/auth/login', $credentials)->assertOk();

    Notification::assertSentToTimes($user, SecurityAlert::class, 1);
    expect($user->authEvents()->where('event', AuthEvent::LoggedIn)->pluck('context')->all())
        ->toBe([['new_device' => true], ['new_device' => false]]);
});

it('locks an account after repeated failures, even for the right password', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('message', 'Too many failed sign-in attempts. Try again in 1 minute.');

    Notification::assertSentTo($user, fn (SecurityAlert $alert): bool => $alert->event === AuthEvent::AccountLocked);
});

it('refuses a suspended account', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!', 'suspended_at' => now()]);

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'This account has been suspended. Contact support.');
});

it('asks for a strong password', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'password' => 'weakpassword',
        'password_confirmation' => 'weakpassword',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('shows an account only its own security log', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $user->authEvents()->create(['event' => AuthEvent::PasswordChanged]);
    $other->authEvents()->create(['event' => AuthEvent::LoggedIn]);

    Passport::actingAs($user);

    $this->getJson('/api/v1/auth/events')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.event', 'password_changed')
        ->assertJsonPath('data.0.label', 'Password changed')
        ->assertJsonPath('meta.total', 1);
});
