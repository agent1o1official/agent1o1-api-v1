<?php

declare(strict_types=1);

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\ConfirmationCode;
use App\Notifications\Auth\SecurityAlert;
use App\Services\Auth\SocialSignInState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

const CODE_VERIFIER = 'a-verifier-only-the-app-that-started-this-knows';

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
    config()->set('app.frontend_url', 'https://beta.example.test');
});

/** Make Google answer the callback as the given person. */
function googleReturns(string $id, string $email, string $name = 'Ada Lovelace'): void
{
    $socialUser = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => $name, 'avatar' => null]);

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('stateless')->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

/** Run the callback and get the one-time code it hands the frontend. */
function codeFromCallback(): string
{
    $location = (string) test()->get('/api/v1/auth/social/google/callback?code=provider-code&state='.SocialSignInState::challengeFor(CODE_VERIFIER))->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return is_string($query['code'] ?? null) ? $query['code'] : '';
}

it('creates a verified account from a new google sign-in', function (): void {
    googleReturns('google-1', 'Ada@Example.com');

    $code = codeFromCallback();

    $this->postJson('/api/v1/auth/social/exchange', ['code' => $code, 'code_verifier' => CODE_VERIFIER])
        ->assertOk()
        ->assertJsonPath('data.user.email', 'ada@example.com')
        ->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);

    $user = User::query()->sole();
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->socialAccounts()->sole()->provider_id)->toBe('google-1');
    Notification::assertNotSentTo($user, fn (SecurityAlert $alert): bool => $alert->event === AuthEvent::SocialAccountLinked);
});

it('links google to an existing account with the same email and alerts the owner', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    googleReturns('google-1', 'ada@example.com');

    $this->postJson('/api/v1/auth/social/exchange', ['code' => codeFromCallback(), 'code_verifier' => CODE_VERIFIER])->assertJsonPath('data.user.id', $user->id);

    expect($user->socialAccounts()->count())->toBe(1);
    Notification::assertSentTo($user, fn (SecurityAlert $alert): bool => $alert->event === AuthEvent::SocialAccountLinked);
});

it('takes each sign-in code once', function (): void {
    googleReturns('google-1', 'ada@example.com');
    $code = codeFromCallback();

    $this->postJson('/api/v1/auth/social/exchange', ['code' => $code, 'code_verifier' => CODE_VERIFIER])->assertOk();
    $this->postJson('/api/v1/auth/social/exchange', ['code' => $code, 'code_verifier' => CODE_VERIFIER])->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('sends a suspended account back to the frontend with an error', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'suspended_at' => now()]);
    googleReturns('google-1', 'ada@example.com');

    $this->get('/api/v1/auth/social/google/callback?code=provider-code')
        ->assertRedirect('https://beta.example.test/oauth/callback?error=Sign-in+failed.+Please+try+again.');
});

it('lets a social-only account delete itself with an emailed code', function (): void {
    googleReturns('google-1', 'ada@example.com');
    $this->postJson('/api/v1/auth/social/exchange', ['code' => codeFromCallback(), 'code_verifier' => CODE_VERIFIER]);
    Passport::actingAs($user = User::query()->sole());

    $this->deleteJson('/api/v1/user', ['confirm_email' => 'ada@example.com'])->assertUnprocessable()->assertJsonValidationErrors('confirmation_code');
    $this->postJson('/api/v1/user/confirmation-code')->assertOk();
    $code = Notification::sent($user, ConfirmationCode::class)->sole()->code;

    $this->deleteJson('/api/v1/user', ['confirm_email' => 'ada@example.com', 'confirmation_code' => $code])->assertNoContent();

    expect(User::query()->find($user->id))->toBeNull();
});

it('does not link a google address google has not verified', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    $socialUser = (new SocialiteUser)->setRaw(['email_verified' => false])->map(['id' => 'google-9', 'email' => 'ada@example.com', 'name' => 'Ada', 'avatar' => null]);
    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('stateless')->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    expect(codeFromCallback())->toBe('')
        ->and($user->socialAccounts()->count())->toBe(0);
});
