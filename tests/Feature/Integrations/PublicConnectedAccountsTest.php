<?php

declare(strict_types=1);

use App\Models\Auth\ApiKey;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::prefix('api/public/v1')->as('public.')->middleware(['api', 'public-api.enabled', 'api-key', 'throttle:public-api'])->group(function (): void {
        require base_path('routes/api/public/integrations.php');
    });
    $this->base = '/api/public/v1';
    $this->workspace = Workspace::factory()->create();
    $key = ApiKey::generate();
    ApiKey::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Provisioning key', 'hashed_key' => ApiKey::hash($key), 'abilities' => ['connectors:manage']]);
    $this->withToken($key);
});

it('adds a team account with no member as its creator, and keeps its key usable on the server', function (): void {
    $connector = Connector::factory()->create(['name' => 'Acme CRM']);

    $this->postJson("{$this->base}/connector-credentials", ['connector_id' => $connector->id, 'name' => 'Production CRM', 'data' => ['api_key' => 'sk_live_supersecret']])
        ->assertCreated()
        ->assertJsonPath('data.connector_credential.name', 'Production CRM')
        ->assertJsonMissingPath('data.connector_credential.data');

    expect(json_encode($this->getJson("{$this->base}/connector-credentials")->assertOk()->json()))->not->toContain('sk_live_supersecret');

    $credential = ConnectorCredential::query()->sole();
    expect($credential->created_by)->toBeNull()
        ->and($credential->data)->toBe(['api_key' => 'sk_live_supersecret']);
});

it('lists only active apps', function (): void {
    Connector::factory()->create();
    Connector::factory()->create(['is_active' => false]);

    $this->getJson("{$this->base}/connectors")->assertOk()->assertJsonCount(1, 'data.connectors');
});

it("does not find another workspace's account", function (): void {
    $foreign = ConnectorCredential::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'connector_id' => Connector::factory()->create()->id, 'name' => 'Theirs', 'data' => ['api_key' => 'x']]);

    $this->getJson("{$this->base}/connector-credentials/{$foreign->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/connector-credentials/{$foreign->id}")->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});
