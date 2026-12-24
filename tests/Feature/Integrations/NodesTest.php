<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Workflows\Validation\ConfigSchemaValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeAppNode;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('app-node-categories');
    resolve(NodeRegistry::class)->register(FakeAppNode::class);
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

it("runs an app's node with the workspace's connected account", function (): void {
    $connector = Connector::factory()->create(['key' => 'acme']);
    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $connector->id, 'name' => 'Main', 'data' => ['api_key' => 'key_123']]);

    $output = resolve(NodeRegistry::class)->resolve('acme_echo')->execute(new NodeContext($this->workspace->id), ['message' => 'hi']);

    expect($output)->toBe(['token' => 'key_123', 'message' => 'hi']);
});

it('lists the nodes with their category and the account picker', function (): void {
    NodeCategory::query()->create(['slug' => 'acme', 'name' => 'Acme', 'kind' => 'app', 'icon' => 'acme', 'color' => '#123456']);

    $this->getJson('/api/v1/nodes?search=echo')
        ->assertOk()
        ->assertJsonPath('data.nodes.0.type', 'acme_echo')
        ->assertJsonPath('data.nodes.0.color', '#123456')
        ->assertJsonPath('data.nodes.0.requires_connector', true)
        ->assertJsonPath('data.nodes.0.config_schema.properties.credential_id.x-connector', 'acme');

    $this->getJson('/api/v1/nodes?category=flow-logic')->assertJsonCount(9, 'data.nodes');
});

it('lets people pin apps but not built-in categories', function (): void {
    $slack = NodeCategory::query()->where('slug', 'slack')->sole();
    $core = NodeCategory::query()->where('slug', 'flow-logic')->sole();

    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => true])->assertOk();
    $this->patchJson("/api/v1/node-categories/{$core->id}/pin", ['is_pinned' => true])->assertNotFound();

    $this->getJson("/api/v1/node-categories/{$slack->id}")->assertJsonPath('data.category.is_pinned', true);
});

it('adds custom nodes with unique types, kept to their workspace', function (): void {
    $category = NodeCategory::query()->where('slug', 'custom')->sole();
    $node = ['category_id' => $category->id, 'name' => 'Lead Score', 'config_schema' => ['type' => 'object']];

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/nodes", $node)->assertCreated()->assertJsonPath('data.node.type', 'lead_score');
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/nodes", $node)->assertJsonPath('data.node.type', 'lead_score_2');

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes?category=custom&search=lead")->assertJsonCount(2, 'data.nodes');

    $elsewhere = CustomNode::query()->create([...$node, 'workspace_id' => Workspace::factory()->create()->id, 'type' => 'other']);
    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/nodes/{$elsewhere->id}")->assertNotFound();
});

it('accepts a choice from a list whose values are numbers, as the editor sends it', function (): void {
    $schema = resolve(NodeRegistry::class)->resolve('discord_create_thread')->configSchema();

    expect($schema['properties']['auto_archive_minutes']['enum'])->toBe(['60', '1440', '4320', '10080'])
        ->and(resolve(ConfigSchemaValidator::class)->issues($schema, ['channel_id' => '123456789012345678', 'name' => 'Release', 'auto_archive_minutes' => '1440']))->toBe([]);
});

it('deletes a workspace\'s own custom node', function (): void {
    $node = CustomNode::query()->create(['workspace_id' => $this->workspace->id, 'category_id' => NodeCategory::query()->where('slug', 'custom')->sole()->id, 'type' => 'lead_score', 'name' => 'Lead score', 'config_schema' => [], 'is_active' => true]);

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/nodes/{$node->id}")->assertNoContent();

    $this->assertModelMissing($node);
});
