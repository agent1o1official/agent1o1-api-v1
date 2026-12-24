<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    createPasswordClient();
    Notification::fake();
});

/** Sign in from a device and get the access token. */
function signInFrom(string $userAgent, string $email = 'ada@example.com'): string
{
    return (string) test()->withHeader('User-Agent', $userAgent)
        ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Str0ng-pass!'])
        ->json('data.tokens.access_token');
}

it('lists the sessions with their device and marks the current one', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    signInFrom('Laptop');
    $this->travel(1)->minute();
    $phone = signInFrom('Phone');

    $sessions = $this->withToken($phone)->getJson('/api/v1/auth/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'data.sessions')
        ->json('data.sessions');

    expect(collect($sessions)->pluck('is_current', 'user_agent')->all())->toBe(['Phone' => true, 'Laptop' => false]);
});

it('says when a session was last used with its timezone', function (): void {
    $this->freezeSecond();
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);

    $this->withToken(signInFrom('Laptop'))->getJson('/api/v1/auth/sessions')
        ->assertOk()
        ->assertJsonPath('data.sessions.0.last_used_at', now()->toJSON());
});

it('signs one session out', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    signInFrom('Laptop');
    $phone = signInFrom('Phone');
    $laptopId = $user->tokens()->where('user_agent', 'Laptop')->value('id');

    $this->withToken($phone)->deleteJson('/api/v1/auth/sessions/'.$laptopId)->assertNoContent();

    expect($user->tokens()->where('revoked', false)->pluck('user_agent')->all())->toBe(['Phone']);
});

it("can't sign out someone else's session", function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'Str0ng-pass!']);
    $other = User::factory()->create(['email' => 'bob@example.com', 'password' => 'Str0ng-pass!']);
    signInFrom('Bob', 'bob@example.com');
    $otherId = $other->tokens()->value('id');

    $this->withToken(signInFrom('Laptop'))->deleteJson('/api/v1/auth/sessions/'.$otherId)->assertNotFound();

    expect($other->tokens()->where('revoked', false)->count())->toBe(1);
});
