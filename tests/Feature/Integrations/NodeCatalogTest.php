<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Integrations\CatalogFunction;
use App\Models\Integrations\CatalogNodeOverride;
use App\Models\Integrations\CatalogVendor;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('app-node-categories');
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

it('lists the node categories in their sort order and needs a signed-in user', function (): void {
    $slugs = $this->getJson('/api/v1/node-categories')->assertOk()->json('data.categories.*.slug');

    expect($slugs)->toBe(NodeCategory::query()->orderBy('sort_order')->pluck('slug')->all());

    resolve('auth')->forgetGuards();
    $this->getJson('/api/v1/node-categories')->assertUnauthorized();
});

it('lists every node that can start a flow under Triggers & Events', function (): void {
    $category = NodeCategory::query()->where('slug', 'triggers-events')->sole();

    $response = $this->getJson("/api/v1/node-categories/{$category->id}")->assertOk();
    $nodes = collect($response->json('data.nodes'));

    expect($nodes->pluck('type'))->toContain('webhook_trigger', 'schedule_trigger', 'gmail_list_messages', 'slack_get_channel_history', 'google_sheets_get_values')
        ->and($nodes->firstWhere('type', 'gmail_list_messages'))->toMatchArray(['name' => 'Gmail: New email', 'category' => 'gmail', 'trigger_mode' => true, 'supports_trigger' => true, 'node_kind' => 'action'])
        ->and($nodes->firstWhere('type', 'schedule_trigger'))->toMatchArray(['node_kind' => 'trigger', 'supports_trigger' => false, 'listed' => true])
        ->and($nodes->firstWhere('type', 'slack_post_message'))->toBeNull();
});

it('keeps the retired manual trigger for saved graphs but does not count it', function (): void {
    $category = NodeCategory::query()->where('slug', 'triggers-events')->sole();

    $response = $this->getJson("/api/v1/node-categories/{$category->id}")->assertOk();

    expect(collect($response->json('data.nodes'))->firstWhere('type', 'manual_trigger')['listed'])->toBeFalse()
        ->and($response->json('data.nodes_count'))->toBe(collect($response->json('data.nodes'))->where('listed', true)->count());

    $listed = collect($this->getJson('/api/v1/node-categories?include_nodes=1')->json('data.categories'))->firstWhere('slug', 'triggers-events');

    expect($listed['nodes_count'])->toBe($response->json('data.nodes_count'))
        ->and(collect($listed['nodes'])->pluck('type'))->toContain('gmail_list_messages');
});

it('keeps the app readers listed under their own app too', function (): void {
    $category = NodeCategory::query()->where('slug', 'gmail')->sole();

    $reader = collect($this->getJson("/api/v1/node-categories/{$category->id}")->assertOk()->json('data.nodes'))->firstWhere('type', 'gmail_list_messages');

    expect($reader)->toMatchArray(['name' => 'Gmail: List Messages', 'supports_trigger' => true, 'listed' => true])
        ->and($reader)->not->toHaveKey('trigger_mode');
});

it('offers the trigger settings on app readers only', function (): void {
    $gmail = NodeCategory::query()->where('slug', 'gmail')->sole();
    $nodes = collect($this->getJson("/api/v1/node-categories/{$gmail->id}")->assertOk()->json('data.nodes'));
    $reader = $nodes->firstWhere('type', 'gmail_list_messages')['config_schema'];

    expect($reader['properties']['activate'])->toMatchArray(['type' => 'boolean', 'x-hidden' => true])
        ->and($reader['properties']['poll_interval_minutes'])->toMatchArray(['type' => 'integer', 'minimum' => 1, 'maximum' => 1440, 'x-advanced' => true])
        ->and($reader['properties'])->toHaveKeys(['credential_id', 'start_from', 'if_already_running', 'max_failures', 'max_runs_per_minute', 'batch_seconds', 'debounce_seconds', 'storm_limit', 'max_concurrent_runs'])
        ->and($nodes->firstWhere('type', 'gmail_send_email')['config_schema']['properties'])->not->toHaveKeys(['activate', 'poll_interval_minutes']);
});

it('leaves a hidden reader out of Triggers & Events', function (): void {
    CatalogNodeOverride::query()->create(['node_type' => 'gmail_list_messages', 'status' => 'hidden']);
    CatalogNodeOverride::query()->create(['node_type' => 'slack_get_channel_history', 'status' => 'beta', 'note' => 'New']);

    $triggers = resolve(NodeCatalog::class)->triggers();

    expect($triggers->pluck('type'))->not->toContain('gmail_list_messages')
        ->and($triggers->firstWhere('type', 'slack_get_channel_history'))->toMatchArray(['flag' => 'beta', 'flag_note' => 'New'])
        ->and(resolve(NodeCatalog::class)->entries('gmail')->firstWhere('type', 'gmail_list_messages'))->toMatchArray(['listed' => false, 'flag' => 'hidden', 'flag_note' => null]);
});

it('keeps a pin on the account, private to that user, and pinning twice keeps one pin', function (): void {
    $slack = NodeCategory::query()->where('slug', 'slack')->sole();
    $owner = $this->workspace->owner;

    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => true])->assertOk()->assertJsonPath('data.is_pinned', true);
    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => true])->assertOk();
    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", [])->assertUnprocessable();

    expect($slack->pinnedByUsers()->count())->toBe(1)
        ->and(collect($this->getJson('/api/v1/node-categories')->json('data.categories'))->firstWhere('slug', 'slack')['is_pinned'])->toBeTrue();

    Passport::actingAs(User::factory()->create());
    expect(collect($this->getJson('/api/v1/node-categories')->json('data.categories'))->firstWhere('slug', 'slack')['is_pinned'])->toBeFalse();
    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => false])->assertOk();

    Passport::actingAs($owner);
    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => false])->assertOk();
    $this->patchJson("/api/v1/node-categories/{$slack->id}/pin", ['is_pinned' => false])->assertOk();

    expect($slack->pinnedByUsers()->count())->toBe(0);
});

it("lists a workspace's built-in nodes and its own, without another workspace's", function (): void {
    $slack = NodeCategory::query()->where('slug', 'slack')->sole();
    CustomNode::query()->create(['workspace_id' => $this->workspace->id, 'category_id' => $slack->id, 'type' => 'slack_helper', 'name' => 'Slack helper', 'config_schema' => ['type' => 'object']]);
    CustomNode::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'category_id' => $slack->id, 'type' => 'foreign', 'name' => 'Foreign Node', 'config_schema' => ['type' => 'object']]);

    $all = collect($this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes")->assertOk()->json('data.nodes'));

    expect($all)->toHaveCount(resolve(NodeCatalog::class)->entries()->count() + 1)
        ->and($all->firstWhere('name', 'Slack helper')['is_custom'])->toBeTrue()
        ->and($all->pluck('name'))->not->toContain('Foreign Node');

    $inSlack = collect($this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes?category=slack")->json('data.nodes'));

    expect($inSlack->where('is_custom', false)->pluck('category')->unique()->all())->toBe(['slack'])
        ->and($inSlack)->toHaveCount(resolve(NodeCatalog::class)->entries('slack')->count() + 1);

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes?search=slack_post_message")->assertJsonPath('data.nodes.*.type', ['slack_post_message']);
});

it('lets a viewer read nodes but not create them', function (): void {
    $category = NodeCategory::query()->where('slug', 'custom')->sole();
    Passport::actingAs(workspaceMember($this->workspace, Role::Viewer));

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes")->assertOk();
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/nodes", ['category_id' => $category->id, 'name' => 'Nope', 'config_schema' => ['type' => 'object']])->assertForbidden();
});

it('files each app under its functions, in their order, and its vendor', function (): void {
    $categories = collect($this->getJson('/api/v1/node-categories')->assertOk()->json('data.categories'))->keyBy('slug');

    expect($categories['gmail'])->toMatchArray([
        'functions' => [['slug' => 'email', 'label' => 'Email', 'order' => 1], ['slug' => 'productivity', 'label' => 'Productivity', 'order' => 5]],
        'vendor' => ['slug' => 'google', 'label' => 'Google'],
    ])
        ->and($categories['slack'])->toMatchArray(['functions' => [['slug' => 'messaging', 'label' => 'Messaging', 'order' => 2]], 'vendor' => null])
        ->and($categories['triggers-events'])->toMatchArray(['functions' => [], 'vendor' => null]);

    $this->getJson("/api/v1/node-categories/{$categories['gmail']['id']}")->assertOk()->assertJsonPath('data.category.vendor.slug', 'google');
});

it('shows a function the way an admin renamed it, and leaves out one that is gone', function (): void {
    CatalogFunction::query()->where('slug', 'email')->update(['label' => 'Mail']);
    CatalogFunction::query()->where('slug', 'productivity')->delete();
    CatalogVendor::query()->where('slug', 'google')->delete();

    $gmail = collect($this->getJson('/api/v1/node-categories')->json('data.categories'))->firstWhere('slug', 'gmail');

    expect(array_column($gmail['functions'], 'label'))->toBe(['Mail'])
        ->and($gmail['vendor'])->toBeNull();
});

it('offers the trigger settings on every app reader, and only there', function (): void {
    $nodes = collect($this->getJson("/api/v1/workspaces/{$this->workspace->id}/nodes")->assertOk()->json('data.nodes'));
    $readers = $nodes->where('supports_trigger', true);

    expect($readers)->not->toBeEmpty();

    foreach ($readers as $reader) {
        expect($reader['config_schema']['properties'])->toHaveKeys(['activate', 'poll_interval_minutes', 'start_from', 'if_already_running', 'max_failures', 'max_runs_per_minute', 'max_concurrent_runs', 'batch_seconds', 'debounce_seconds', 'storm_limit'], $reader['type']);
    }

    expect($nodes->firstWhere('type', 'gmail_list_messages')['config_schema']['properties'])
        ->activate->toMatchArray(['type' => 'boolean', 'x-hidden' => true])
        ->and($nodes->firstWhere('type', 'slack_post_message')['config_schema']['properties'])->not->toHaveKey('activate');
});
