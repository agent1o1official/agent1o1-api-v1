<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // The null broadcaster lets everyone in, so authorize the way Reverb does.
    config()->set('broadcasting.default', 'reverb');
    config()->set('broadcasting.connections.reverb', ['driver' => 'reverb', 'key' => 'key', 'secret' => 'secret', 'app_id' => 'app', 'options' => []]);
    require base_path('routes/channels.php');
});

it('lets members listen to their own Orb channel only', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Passport::actingAs($user);

    $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-orb.{$user->id}"])
        ->assertOk();
    $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-orb.{$other->id}"])
        ->assertForbidden();
});
