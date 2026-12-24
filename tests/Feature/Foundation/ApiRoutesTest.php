<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('answers an unknown endpoint in the api envelope', function (string $uri): void {
    $this->getJson($uri)
        ->assertNotFound()
        ->assertExactJson(['success' => false, 'statusCode' => 404, 'message' => 'Endpoint not found']);
})->with(['/api/v1/missing', '/api/hooks/missing']);

it('needs a passport token to authorize broadcast channels', function (): void {
    $user = User::factory()->create();

    $this->postJson('/api/broadcasting/auth', ['channel_name' => 'private-App.Models.User.'.$user->id])
        ->assertUnauthorized();

    Passport::actingAs($user);

    $this->postJson('/api/broadcasting/auth', ['channel_name' => 'private-App.Models.User.'.$user->id])
        ->assertOk();
});
