<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $client = resolve(ClientRepository::class)->createPasswordGrantClient('Agent1o1', 'users', confidential: true);

    config()->set('passport.password_client_id', $client->getKey());
    config()->set('passport.password_client_secret', $client->plainSecret);
});

/** Get the refresh token cookie a sign-in set. */
function refreshTokenFrom(TestResponse $response): string
{
    return (string) $response->getCookie('refresh_token', decrypt: false)?->getValue();
}

it('registers an account and signs it in', function (): void {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Lovelace',
        'email' => ' Ada@Example.com ',
        'password' => 'a-long-password',
        'password_confirmation' => 'a-long-password',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'ada@example.com')
        ->assertJsonStructure(['data' => ['tokens' => ['token_type', 'expires_in', 'access_token']]])
        ->assertJsonMissingPath('data.tokens.refresh_token');

    expect(refreshTokenFrom($response))->not->toBeEmpty()
        ->and(User::query()->sole()->email)->toBe('ada@example.com');
});

it('refuses an email that is already taken', function (): void {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada',
        'email' => 'ADA@example.com',
        'password' => 'a-long-password',
        'password_confirmation' => 'a-long-password',
    ])->assertUnprocessable()->assertJsonPath('success', false)->assertJsonValidationErrors('email');
});

it('logs in with the right password only', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

    $this->postJson('/api/v1/auth/login', ['email' => 'Ada@Example.com', 'password' => 'a-long-password'])
        ->assertOk()
        ->assertJsonPath('data.user.email', 'ada@example.com');
});

it('swaps a refresh token for new tokens once', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $refreshToken = refreshTokenFrom($this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'a-long-password']));

    $refreshed = $this->withCredentials()->withUnencryptedCookie('refresh_token', $refreshToken)->postJson('/api/v1/auth/refresh');

    $refreshed->assertOk()->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);
    expect(refreshTokenFrom($refreshed))->not->toBe($refreshToken);

    $this->withCredentials()->withUnencryptedCookie('refresh_token', $refreshToken)->postJson('/api/v1/auth/refresh')
        ->assertUnprocessable();
});

it('asks for a refresh token cookie', function (): void {
    $this->postJson('/api/v1/auth/refresh')->assertUnauthorized();
});

it('logs out the current session', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $accessToken = $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'a-long-password'])
        ->json('data.tokens.access_token');

    $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertNoContent();

    resolve('auth')->forgetGuards();

    $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertUnauthorized();
});

it('logs out every session', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'a-long-password']);
    $credentials = ['email' => 'ada@example.com', 'password' => 'a-long-password'];

    $first = $this->postJson('/api/v1/auth/login', $credentials)->json('data.tokens.access_token');
    $this->postJson('/api/v1/auth/login', $credentials);

    $this->withToken($first)->postJson('/api/v1/auth/logout-all')->assertNoContent();

    expect($user->tokens()->where('revoked', false)->count())->toBe(0);
});

it('slows down repeated sign-in attempts for one email', function (): void {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong-password'])
        ->assertTooManyRequests()
        ->assertJsonPath('success', false);
});
