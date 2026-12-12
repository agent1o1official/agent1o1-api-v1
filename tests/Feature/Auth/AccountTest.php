<?php

declare(strict_types=1);

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\ConfirmEmailChange;
use App\Notifications\Auth\SecurityAlert;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
    config()->set('app.frontend_url', 'https://beta.example.test');
});

it('sends a verification email on sign-up', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'password' => 'Str0ng-pass!',
        'password_confirmation' => 'Str0ng-pass!',
    ])->assertCreated();

    Notification::assertSentTo(User::query()->sole(), VerifyEmail::class);
});

it('verifies the email from a signed link and lands on the frontend', function (): void {
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('internal.auth.verify-email', now()->addHour(), ['id' => $user->id, 'hash' => hash('sha256', $user->email)]);

    $this->get($link)->assertRedirect('https://beta.example.test/verify-email?status=verified');

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
});

it('refuses a tampered verification link', function (): void {
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('internal.auth.verify-email', now()->addHour(), ['id' => $user->id, 'hash' => hash('sha256', $user->email)]);

    $this->get($link.'x')->assertRedirect('https://beta.example.test/verify-email?status=expired');

    expect($user->fresh()?->hasVerifiedEmail())->toBeFalse();
});

it('shows and renames the signed-in user', function (): void {
    Passport::actingAs($user = User::factory()->create(['name' => 'Ada']));

    $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('data.user.id', $user->id);

    $this->patchJson('/api/v1/user', ['name' => 'Ada Lovelace'])
        ->assertOk()
        ->assertJsonPath('data.user.name', 'Ada Lovelace');
});

it('keeps a new email pending until the new mailbox confirms it', function (): void {
    Passport::actingAs($user = User::factory()->create(['email' => 'ada@example.com']));

    $this->patchJson('/api/v1/user', ['email' => 'Ada@New.example'])
        ->assertOk()
        ->assertJsonPath('data.user.email', 'ada@example.com')
        ->assertJsonPath('data.user.pending_email', 'ada@new.example');

    Notification::assertSentOnDemand(ConfirmEmailChange::class, fn (ConfirmEmailChange $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ada@new.example');
    Notification::assertSentTo($user, fn (SecurityAlert $alert): bool => $alert->event === AuthEvent::EmailChangeRequested);

    $link = URL::temporarySignedRoute('internal.auth.confirm-email-change', now()->addHour(), ['id' => $user->id, 'hash' => hash('sha256', 'ada@new.example')]);

    $this->get($link)->assertRedirect('https://beta.example.test/settings/account?email_change=confirmed');

    expect($user->fresh()?->email)->toBe('ada@new.example')
        ->and($user->fresh()?->pending_email)->toBeNull();
});

it('cancels a pending email change', function (): void {
    Passport::actingAs(User::factory()->create(['pending_email' => 'ada@new.example']));

    $this->deleteJson('/api/v1/user/pending-email')->assertOk()->assertJsonPath('data.user.pending_email', null);
});

it('deletes the account after the email and password are confirmed', function (): void {
    Passport::actingAs($user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']));

    $this->deleteJson('/api/v1/user', ['confirm_email' => 'ada@example.com', 'current_password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $this->deleteJson('/api/v1/user', ['confirm_email' => 'ada@example.com', 'current_password' => 'Str0ng-pass!'])
        ->assertNoContent();

    expect(User::query()->find($user->id))->toBeNull();
});
