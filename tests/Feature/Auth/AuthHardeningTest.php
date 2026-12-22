<?php

declare(strict_types=1);

use App\Actions\Auth\CompleteTwoFactorChallenge;
use App\Actions\Auth\SignInWithProvider;
use App\Data\Auth\ProviderUser;
use App\Enums\Workspaces\Role;
use App\Models\Auth\ApiKey;
use App\Models\Auth\DataExport;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Services\Auth\DataExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
});

/** Make a user with two-factor already on, and get them with their secret. */
function userWithTwoFactor(): array
{
    $secret = resolve(Google2FA::class)->generateSecretKey();
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => [], 'two_factor_confirmed_at' => now()])->save();

    return [$user, $secret];
}

/** Pass the password step and get the two-factor challenge. */
function startChallenge(): string
{
    return (string) test()->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])->json('data.two_factor_challenge');
}

it("doesn't let a member without the invite permission invite through onboarding", function (): void {
    $workspace = Workspace::factory()->create();
    $viewer = workspaceMember($workspace, Role::Viewer);
    $viewer->forceFill(['current_workspace_id' => $workspace->id])->save();
    Passport::actingAs($viewer);

    $this->postJson('/api/v1/onboarding/invite-team', ['emails' => ['eve@example.com'], 'role' => 'admin'])->assertForbidden();

    expect(WorkspaceInvitation::query()->count())->toBe(0);
});

it('locks the account after wrong two-factor codes spread over several challenges', function (): void {
    userWithTwoFactor();

    foreach ([3, 2] as $guesses) {
        $challenge = startChallenge();

        foreach (range(1, $guesses) as $attempt) {
            $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => 'wrong']);
        }
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'])->assertTooManyRequests();
});

it("checks one account's two-factor codes one at a time", function (): void {
    [$user, $secret] = userWithTwoFactor();
    $challenge = startChallenge();
    Cache::lock(CompleteTwoFactorChallenge::lockKey($user->id), 30)->get();

    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => $challenge, 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])
        ->assertTooManyRequests();
});

it('takes each authenticator code once', function (): void {
    [, $secret] = userWithTwoFactor();
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => startChallenge(), 'code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/2fa/verify', ['challenge_token' => startChallenge(), 'code' => $code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

it("doesn't turn two-factor off by enabling it again", function (): void {
    [$user] = userWithTwoFactor();
    Passport::actingAs($user);

    $this->postJson('/api/v1/auth/2fa/enable', ['current_password' => 'Str0ng-pass!'])->assertUnprocessable();

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeTrue();
});

it('drops a pending email change when the password changes', function (): void {
    $user = User::factory()->create(['password' => 'Str0ng-pass!']);
    $user->forceFill(['pending_email' => 'mallory@example.com', 'pending_email_requested_at' => now()])->save();
    Passport::actingAs($user);

    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => 'Str0ng-pass!',
        'password' => 'N3w-pass-word!',
        'password_confirmation' => 'N3w-pass-word!',
    ])->assertNoContent();

    expect($user->fresh()?->pending_email)->toBeNull();
});

it("takes an unverified account away from whoever signed it up when the mailbox's owner signs in with google", function (): void {
    $squatted = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!', 'email_verified_at' => null]);

    $user = resolve(SignInWithProvider::class)->handle(new ProviderUser(provider: 'google', id: 'google-1', email: 'ada@example.com', name: 'Ada', avatar: null));

    expect($user->id)->toBe($squatted->id)
        ->and($user->fresh()?->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('Str0ng-pass!', (string) $user->fresh()?->password))->toBeFalse();
});

it('refuses a provider sign-in that shares no email', function (): void {
    expect(fn (): User => resolve(SignInWithProvider::class)->handle(new ProviderUser(provider: 'github', id: 'github-1', email: '', name: 'Ada', avatar: null)))
        ->toThrow(ValidationException::class)
        ->and(User::query()->count())->toBe(0);
});

it('keeps listing a session whose access token ran out but can still be renewed', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    $credentials = ['email' => 'ada@example.com', 'password' => 'Str0ng-pass!'];
    $this->postJson('/api/v1/auth/login', $credentials)->assertOk();
    $this->travel(2)->hours();
    $token = (string) $this->postJson('/api/v1/auth/login', $credentials)->json('data.tokens.access_token');

    $this->withToken($token)->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(2, 'data.sessions');
});

it('stores an API key expiry given with an offset as the same moment', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);
    $expiresAt = now()->addDay()->startOfSecond();

    $this->postJson("/api/v1/workspaces/{$workspace->id}/api-keys", [
        'name' => 'Deploy script',
        'abilities' => ['*'],
        'expires_at' => $expiresAt->setTimezone('+05:00')->toIso8601String(),
    ])->assertCreated();

    expect(ApiKey::query()->sole()->expires_at?->getTimestamp())->toBe($expiresAt->getTimestamp());
});

it('refuses the key of a deleted workspace', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);
    $key = (string) $this->postJson("/api/v1/workspaces/{$workspace->id}/api-keys", ['name' => 'Deploy script', 'abilities' => ['*']])->json('data.plain_text_key');
    resolve('auth')->forgetGuards();
    $workspace->delete();

    $this->withToken($key)->getJson('/api/public/v1/me')->assertUnauthorized();
});

it('leaves no export file behind for an account deleted while it was being made', function (): void {
    Storage::fake();
    $user = User::factory()->create();
    $export = DataExport::query()->create(['user_id' => $user->id])->refresh()->load('user');
    $user->delete();

    resolve(DataExports::class)->build($export);

    Storage::assertMissing("data-exports/{$user->id}/{$export->id}.zip");
});
