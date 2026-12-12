<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('rejects api requests without a token', function (): void {
    $this->getJson('/api/user')->assertUnauthorized();
});

it('accepts api requests with a passport token', function (): void {
    $user = User::factory()->create();

    Passport::actingAs($user);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});
