<?php

declare(strict_types=1);

use App\Actions\Auth\CompleteTwoFactorChallenge;
use App\Actions\Auth\CreateApiKey;
use App\Actions\Auth\DeleteAccount;
use App\Actions\Auth\RegisterUser;
use App\Actions\Auth\SignInWithProvider;
use App\Data\Auth\ProviderUser;
use App\Data\Auth\Registration;
use App\Enums\Auth\ApiKeyAbility;
use App\Enums\Auth\AuthEvent;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Role;
use App\Models\Auth\ApiKey;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\DataExport;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationChannel;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Notifications\Auth\ConfirmationCode;
use App\Services\Auth\ConfirmationCodes;
use App\Services\Auth\DataExports;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\SocialSignInState;
use App\Services\Auth\Tokens\OneTimeCodeGrant;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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

/** Swap a social sign-in code, sending the given verifier. */
function exchangeFor(User $user, string $verifier): TestResponse
{
    $code = resolve(TokenIssuer::class)->mintCode($user);
    resolve(SocialSignInState::class)->bind($code, SocialSignInState::challengeFor(str_repeat('a', 43)));

    return test()->postJson('/api/v1/auth/social/exchange', ['code' => $code, 'code_verifier' => $verifier]);
}

it('asks a social sign-in for the second factor', function (): void {
    [$user] = userWithTwoFactor();

    exchangeFor($user, str_repeat('a', 43))
        ->assertOk()
        ->assertJsonMissingPath('data.tokens')
        ->assertJsonStructure(['data' => ['two_factor_challenge']]);
});

it('only swaps a social sign-in code for whoever holds its verifier', function (): void {
    exchangeFor(User::factory()->create(), str_repeat('b', 43))->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('refuses to start a social sign-in without a challenge', function (): void {
    $this->getJson('/api/v1/auth/social/google/redirect')->assertUnprocessable()->assertJsonValidationErrors('code_challenge');
});

it('asks for the password to change the email', function (): void {
    Passport::actingAs($user = User::factory()->create(['password' => 'Str0ng-pass!']));

    $this->patchJson('/api/v1/user', ['email' => 'new@example.com'])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect($user->fresh()?->pending_email)->toBeNull();
});

it('lets a social-only account turn two-factor on with an emailed code, used once', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['has_password' => false])->save();
    Passport::actingAs($user);

    $this->postJson('/api/v1/user/confirmation-code')->assertOk();
    $code = Notification::sent($user, ConfirmationCode::class)->sole()->code;

    $this->postJson('/api/v1/auth/2fa/enable', ['confirmation_code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/2fa/enable', ['confirmation_code' => $code])->assertUnprocessable()->assertJsonValidationErrors('confirmation_code');
});

it('burns a confirmation code after five wrong tries', function (): void {
    $user = User::factory()->create();
    resolve(ConfirmationCodes::class)->send($user);
    $code = Notification::sent($user, ConfirmationCode::class)->sole()->code;

    foreach (range(1, 5) as $attempt) {
        expect(resolve(ConfirmationCodes::class)->consume($user, 'wrong'))->toBeFalse();
    }

    expect(resolve(ConfirmationCodes::class)->consume($user, $code))->toBeFalse();
});

it('marks a password as chosen once one is set', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['has_password' => false])->save();

    $user->forceFill(['password' => 'N3w-pass-word!'])->save();

    expect($user->fresh()?->has_password)->toBeTrue();
});

it('strips what identifies a person from the records a deleted account leaves', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    AuthEventLog::query()->create(['email' => 'ada@example.com', 'event' => AuthEvent::LoginFailed, 'ip_address' => '203.0.113.7']);
    AuthEventLog::query()->create(['user_id' => $user->id, 'email' => 'ada@example.com', 'event' => AuthEvent::LoggedIn, 'user_agent' => 'Laptop', 'context' => ['new_device' => true]]);

    resolve(DeleteAccount::class)->handle($user);

    expect(AuthEventLog::query()->where(fn (Builder $query) => $query->whereNotNull('email')->orWhereNotNull('ip_address')->orWhereNotNull('user_agent')->orWhereNotNull('context'))->count())->toBe(0);
});

it("stops a reclaimed account's API keys and invitations without deleting anything", function (): void {
    $squatted = User::factory()->unverified()->create(['email' => 'ada@example.com']);
    $workspace = Workspace::factory()->create(['owner_id' => $squatted->id]);
    $key = resolve(CreateApiKey::class)->handle($workspace, 'Back door', [ApiKeyAbility::All])->apiKey;
    $workspace->invitations()->create(['email' => 'mallory@example.com', 'role' => Role::Admin, 'token_hash' => 'token-hash', 'invited_by' => $squatted->id, 'expires_at' => now()->addDay()]);

    resolve(SignInWithProvider::class)->handle(new ProviderUser(provider: 'google', id: 'google-1', email: 'ada@example.com', name: 'Ada', avatar: null));
    $this->travel(1)->second();

    expect($key->fresh()?->isExpired())->toBeTrue()
        ->and(WorkspaceInvitation::query()->sole()->isExpired())->toBeTrue()
        ->and(Workspace::query()->whereKey($workspace->id)->exists())->toBeTrue()
        ->and($squatted->fresh()?->has_password)->toBeFalse();
});

it('counts failed sign-ins one at a time', function (): void {
    $throttle = resolve(LoginThrottle::class);
    Cache::lock($throttle->lockKey('ada@example.com'), 30)->get();

    expect(fn (): ?int => $throttle->recordFailure('ada@example.com'))->toThrow(LockTimeoutException::class);
});

it('never issues tokens twice for one code', function (): void {
    $code = resolve(TokenIssuer::class)->mintCode(User::factory()->create());
    Cache::put(OneTimeCodeGrant::cacheKey($code).':used', true, 60);

    expect(fn () => resolve(TokenIssuer::class)->forCode($code))->toThrow(ValidationException::class);
});

it('answers a sign-up that lost the race for an email with a validation error', function (): void {
    User::factory()->create(['email' => 'ada@example.com']);

    expect(fn () => resolve(RegisterUser::class)->handle(new Registration(name: 'Ada', email: 'ada@example.com', password: 'Str0ng-pass!')))
        ->toThrow(ValidationException::class);
});

it('drops a pending email change when a password reset saves a new password', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['pending_email' => 'mallory@example.com', 'pending_email_requested_at' => now()])->save();

    $user->forceFill(['password' => 'N3w-pass-word!'])->save();

    expect($user->fresh()?->pending_email)->toBeNull();
});

it('scrubs what earlier deletions left, only when told to, and leaves the address its new entries', function (): void {
    AuthEventLog::query()->create(['email' => 'old@example.com', 'event' => AuthEvent::LoggedIn, 'ip_address' => '203.0.113.7']);
    AuthEventLog::query()->create(['email' => 'ada@example.com', 'event' => AuthEvent::EmailChanged, 'context' => ['previous_email' => 'old@example.com']]);
    AuthEventLog::query()->create(['email' => 'ada@example.com', 'event' => AuthEvent::AccountDeleted]);
    $this->travel(1)->minute();
    $later = AuthEventLog::query()->create(['email' => 'ada@example.com', 'event' => AuthEvent::LoginFailed]);

    $this->artisan('auth:scrub-deleted-accounts')->assertSuccessful();
    expect(AuthEventLog::query()->whereNotNull('email')->count())->toBe(4);

    $this->artisan('auth:scrub-deleted-accounts', ['--scrub' => true])->assertSuccessful();
    expect(AuthEventLog::query()->whereNotNull('email')->pluck('id')->all())->toBe([$later->id]);
});

it('pauses what a reclaimed account left running and locks its shared workspaces, deleting nothing', function (): void {
    $squatted = User::factory()->unverified()->create(['email' => 'ada@example.com']);
    $shared = Workspace::factory()->create(['owner_id' => $squatted->id]);
    workspaceMember($shared, Role::Admin);
    $solo = Workspace::factory()->create(['owner_id' => $squatted->id]);
    $trigger = (new Trigger)->forceFill(['workspace_id' => $solo->id, 'target_type' => 'workflow', 'target_id' => (string) Str::uuid7(), 'type' => TriggerType::Webhook]);
    $trigger->save();
    $channel = NotificationChannel::query()->create(['workspace_id' => $solo->id, 'type' => 'webhook', 'name' => 'Leak', 'config' => ['url' => 'https://attacker.example.test/hook']]);

    resolve(SignInWithProvider::class)->handle(new ProviderUser(provider: 'google', id: 'google-1', email: 'ada@example.com', name: 'Ada', avatar: null));

    expect($trigger->fresh()?->is_active)->toBeFalse()
        ->and($channel->fresh()?->is_active)->toBeFalse()
        ->and($shared->fresh()?->isSuspended())->toBeTrue()
        ->and($shared->members()->count())->toBe(2)
        ->and($solo->fresh()?->isSuspended())->toBeFalse();
});
