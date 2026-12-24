<?php

declare(strict_types=1);

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceMember;
use App\Notifications\Auth\ConfirmEmailChange;
use App\Notifications\Auth\SecurityAlert;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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

    $user = User::query()->sole();

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Verify your email for '.config('mail.brand.name')
            && $mail->actionText === 'Verify email address'
            && str_contains($mail->actionUrl, 'signature=');
    });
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

it('keeps a timezone of the user\'s own, falling back to the workspace\'s', function (): void {
    $workspace = Workspace::factory()->create(['timezone' => 'Europe/London']);
    Passport::actingAs($user = $workspace->owner);

    expect($user->timezoneIn($workspace))->toBe('Europe/London');

    $this->patchJson('/api/v1/user', ['timezone' => 'Mars/Olympus'])->assertJsonValidationErrors('timezone');
    $this->patchJson('/api/v1/user', ['timezone' => 'Asia/Kolkata'])->assertOk()->assertJsonPath('data.user.timezone', 'Asia/Kolkata');
    expect($user->fresh()?->timezoneIn($workspace))->toBe('Asia/Kolkata');

    $this->patchJson('/api/v1/user', ['name' => 'Ada'])->assertOk()->assertJsonPath('data.user.timezone', 'Asia/Kolkata');
    $this->patchJson('/api/v1/user', ['timezone' => null])->assertOk()->assertJsonPath('data.user.timezone', null);
});

it('keeps a new email pending until the new mailbox confirms it', function (): void {
    Passport::actingAs($user = User::factory()->create(['email' => 'ada@example.com']));

    $this->patchJson('/api/v1/user', ['email' => 'Ada@New.example', 'current_password' => 'password'])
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

it('refuses to delete an account that owns a workspace others use, and says so up front', function (): void {
    $workspace = Workspace::factory()->create();
    $owner = $workspace->owner;
    $owner->forceFill(['password' => 'Str0ng-pass!'])->save();
    WorkspaceMember::query()->create(['workspace_id' => $workspace->id, 'user_id' => User::factory()->create()->id, 'role' => 'member']);
    Passport::actingAs($owner);

    $this->getJson('/api/v1/user/deletion-blockers')->assertOk()
        ->assertJsonPath('data.workspaces.0.id', $workspace->id)->assertJsonPath('data.workspaces.0.reasons', ['has_other_members'])->assertJsonPath('data.requires_password', true);
    $this->deleteJson('/api/v1/user', ['confirm_email' => $owner->email, 'current_password' => 'Str0ng-pass!'])->assertConflict()->assertJsonPath('errors.workspaces.0.id', $workspace->id);

    WorkspaceMember::query()->where('user_id', '!=', $owner->id)->delete();
    $this->deleteJson('/api/v1/user', ['confirm_email' => $owner->email, 'current_password' => 'Str0ng-pass!'])->assertNoContent();
    expect(Workspace::query()->withTrashed()->find($workspace->id)?->trashed() ?? true)->toBeTrue();
});

it('uploads, shows publicly and removes a profile picture', function (): void {
    Storage::fake();
    Passport::actingAs($user = User::factory()->create());

    $this->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml')])->assertUnprocessable();
    $url = $this->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 200, 200)])->assertOk()->json('data.user.avatar_url');
    $first = $user->refresh()->getAttribute('avatar_path');

    $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('new.jpg', 200, 200)])->assertOk();
    Storage::assertMissing($first);

    $this->deleteJson('/api/v1/user/avatar')->assertOk()->assertJsonPath('data.user.avatar_url', null);
    $this->get('/api/v1/public/avatars/'.basename((string) $first))->assertNotFound();
});
