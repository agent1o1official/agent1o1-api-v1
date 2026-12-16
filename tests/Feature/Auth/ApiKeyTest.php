<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\ApiKey;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

/** Create a key as the workspace owner and get its plain text. */
function createApiKey(Workspace $workspace, array $abilities = ['*'], ?string $expiresAt = null): string
{
    Passport::actingAs($workspace->owner);

    $plainTextKey = (string) test()->postJson("/api/v1/workspaces/{$workspace->id}/api-keys", array_filter([
        'name' => 'Deploy script',
        'abilities' => $abilities,
        'expires_at' => $expiresAt,
    ]))->assertCreated()->json('data.plain_text_key');

    resolve('auth')->forgetGuards();

    return $plainTextKey;
}

it('creates a key shown once and stores only its hash', function (): void {
    $workspace = Workspace::factory()->create();

    $plainTextKey = createApiKey($workspace);

    expect($plainTextKey)->toMatch(ApiKey::PATTERN)
        ->and(ApiKey::query()->sole()->hashed_key)->toBe(hash('sha256', $plainTextKey));

    Passport::actingAs($workspace->owner);
    $this->getJson("/api/v1/workspaces/{$workspace->id}/api-keys")
        ->assertOk()
        ->assertJsonMissingPath('data.api_keys.0.hashed_key')
        ->assertJsonPath('data.api_keys.0.name', 'Deploy script');
});

it('signs public api calls in with the key', function (): void {
    $workspace = Workspace::factory()->create();
    $plainTextKey = createApiKey($workspace);

    $this->withToken($plainTextKey)->getJson('/api/public/v1/me')
        ->assertOk()
        ->assertJsonPath('data.workspace.id', $workspace->id)
        ->assertJsonPath('data.api_key.name', 'Deploy script');

    expect(ApiKey::query()->sole()->last_used_at)->not->toBeNull();
});

it('refuses missing, mistyped, expired and revoked keys', function (): void {
    $workspace = Workspace::factory()->create();
    $plainTextKey = createApiKey($workspace, expiresAt: now()->addDay()->toIso8601String());

    $this->getJson('/api/public/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Missing API key.');
    $this->withToken(substr($plainTextKey, 0, -1).(str_ends_with($plainTextKey, 'x') ? 'y' : 'x'))->getJson('/api/public/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Invalid API key.');

    $this->travel(2)->days();
    $this->withToken($plainTextKey)->getJson('/api/public/v1/me')->assertUnauthorized()->assertJsonPath('message', 'This API key has expired.');
});

it('stops a key working once it is revoked', function (): void {
    $workspace = Workspace::factory()->create();
    $plainTextKey = createApiKey($workspace);

    Passport::actingAs($workspace->owner);
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/api-keys/".ApiKey::query()->sole()->id)->assertNoContent();
    resolve('auth')->forgetGuards();

    $this->withToken($plainTextKey)->getJson('/api/public/v1/me')->assertUnauthorized();
    expect($workspace->auditLogs()->pluck('action')->map->value->all())->toContain('api_key.created', 'api_key.revoked');
});

it('lets only admins create keys', function (): void {
    $editor = User::factory()->create();
    $workspace = Workspace::factory()->withMember($editor, Role::Editor)->create();
    Passport::actingAs($editor);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/api-keys")->assertOk();
    $this->postJson("/api/v1/workspaces/{$workspace->id}/api-keys", ['name' => 'x', 'abilities' => ['*']])->assertForbidden();
});

it('hides the public api and its keys when switched off', function (): void {
    $workspace = Workspace::factory()->create();
    $plainTextKey = createApiKey($workspace);
    config()->set('app.public_api_enabled', false);

    $this->withToken($plainTextKey)->getJson('/api/public/v1/me')->assertNotFound();

    Passport::actingAs($workspace->owner);
    $this->getJson("/api/v1/workspaces/{$workspace->id}/api-keys")->assertNotFound();
});
