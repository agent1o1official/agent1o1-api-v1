<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Integrations\Connector;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Templates\Template;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

const CATALOG_API = '/api/super-admin/v1/catalog';

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Operator);
    $this->headers = superAdminHeaders($this->admin);
});

it('switches a connector off and marks an app category in an outage, audited', function (): void {
    $connector = Connector::factory()->create(['is_active' => true]);
    $category = NodeCategory::query()->create(['slug' => 'gmail-x', 'name' => 'Gmail']);

    $this->patchJson(CATALOG_API."/connectors/{$connector->id}", ['is_active' => false, 'reason' => 'Google revoked our app'], $this->headers)->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson(CATALOG_API."/app-categories/{$category->id}", ['status' => 'outage', 'status_note' => 'Google is down'], $this->headers)->assertOk()->assertJsonPath('data.status', 'outage');

    expect(SuperAdminAuditLog::query()->whereIn('action', ['catalog.connector.updated', 'catalog.category.updated'])->count())->toBe(2);
    $this->getJson(CATALOG_API.'/health', $this->headers)->assertOk()->assertJsonPath('data.not_operational.0.slug', 'gmail-x');
});

it('publishes a workspace template for everyone and hides it', function (): void {
    $workspace = Workspace::factory()->create();
    $template = Template::query()->create(['workspace_id' => $workspace->id, 'type' => 'workflow', 'name' => 'Lead intake', 'slug' => 'lead-intake', 'content' => ['nodes' => []]]);

    $id = $this->postJson(CATALOG_API."/templates/{$template->id}/publish", ['reason' => 'Great starter for sales'], $this->headers)->assertCreated()->json('data.id');
    $this->getJson(CATALOG_API.'/templates?type=workflow', $this->headers)->assertOk()->assertJsonPath('data.0.id', $id);
    $this->patchJson(CATALOG_API."/templates/{$id}", ['is_featured' => true], $this->headers)->assertOk()->assertJsonPath('data.is_featured', true);

    $this->deleteJson(CATALOG_API."/templates/{$id}", ['reason' => 'Replaced by a better one'], $this->headers)->assertNoContent();
    expect(Template::query()->whereNull('workspace_id')->whereNull('hidden_at')->count())->toBe(0);
});

it('keeps the catalogue from finance', function (): void {
    $finance = superAdmin(SuperAdminRole::Finance);

    $this->getJson(CATALOG_API.'/connectors', superAdminHeaders($finance))->assertForbidden();
});

it('files apps under functions and vendors, moves them, flags a node and undoes a change', function (): void {
    $this->postJson(CATALOG_API.'/taxonomy/functions', ['slug' => 'email', 'label' => 'Email', 'reason' => 'Filing mail apps together'], $this->headers)->assertCreated();
    $vendor = $this->postJson(CATALOG_API.'/taxonomy/vendors', ['slug' => 'google', 'label' => 'Google', 'reason' => 'Grouping Google apps'], $this->headers)->assertCreated()->json('data.id');
    $gmail = NodeCategory::query()->create(['slug' => 'gmail', 'name' => 'Gmail', 'sort_order' => 0]);
    $other = NodeCategory::query()->create(['slug' => 'notion-x', 'name' => 'Notion', 'sort_order' => 1]);

    $this->postJson(CATALOG_API.'/app-categories/bulk', ['ids' => [$gmail->id], 'field' => 'vendor', 'value' => 'google', 'reason' => 'Gmail is made by Google'], $this->headers)->assertOk()->assertJsonPath('data.updated', 1);
    $this->patchJson(CATALOG_API."/app-categories/{$gmail->id}", ['functions' => ['email'], 'reason' => 'Gmail is an email app'], $this->headers)->assertOk();
    $this->getJson(CATALOG_API.'/taxonomy', $this->headers)->assertOk()->assertJsonPath('data.vendors.0.apps', 1)->assertJsonPath('data.functions.0.apps', 1);
    $this->deleteJson(CATALOG_API."/taxonomy/vendors/{$vendor}", ['reason' => 'Trying to remove a used vendor'], $this->headers)->assertConflict();

    $this->postJson(CATALOG_API."/app-categories/{$gmail->id}/move", ['direction' => 'down', 'reason' => 'Notion should come first'], $this->headers)->assertOk();
    expect($gmail->refresh()->sort_order)->toBeGreaterThan($other->refresh()->sort_order);

    $this->patchJson(CATALOG_API."/app-categories/{$gmail->id}/nodes/gmail_add_label", ['status' => 'hidden', 'note' => 'Broken upstream', 'reason' => 'Labels API is failing'], $this->headers)->assertOk();
    expect(resolve(NodeCatalog::class)->entries('gmail')->firstWhere('type', 'gmail_add_label'))->toMatchArray(['listed' => false, 'flag' => 'hidden']);

    $show = $this->getJson(CATALOG_API."/app-categories/{$gmail->id}", $this->headers)->assertOk()->assertJsonPath('data.vendor', 'google');
    $bulk = collect($show->json('data.history'))->firstWhere('action', 'catalog.app.bulk_updated');
    $this->postJson(CATALOG_API."/app-categories/{$gmail->id}/history/{$bulk['id']}/revert", ['reason' => 'Undoing the vendor change'], $this->headers)->assertOk();
    expect($gmail->refresh()->vendor)->toBeNull();
});

it('features platform templates in bulk', function (): void {
    $templates = collect(['one', 'two'])->map(fn (string $slug): Template => Template::query()->create(['workspace_id' => null, 'type' => 'workflow', 'name' => $slug, 'slug' => $slug, 'content' => ['nodes' => []]]));

    $this->postJson(CATALOG_API.'/templates/bulk', ['ids' => $templates->pluck('id')->all(), 'action' => 'feature', 'reason' => 'Highlight the launch set'], $this->headers)->assertOk()->assertJsonPath('data.updated', 2);

    expect(Template::query()->where('is_featured', true)->count())->toBe(2);
});

it('hides a platform template from workspaces and shows it again, and lists workspaces\' templates to publish', function (): void {
    $workspace = Workspace::factory()->create();
    $platform = Template::query()->create(['type' => 'workflow', 'name' => 'Starter', 'slug' => 'starter', 'content' => []]);
    $theirs = Template::query()->create(['workspace_id' => $workspace->id, 'type' => 'workflow', 'name' => 'Theirs', 'slug' => 'theirs', 'content' => []]);

    $this->getJson(CATALOG_API.'/templates?scope=workspace', $this->headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $theirs->id);
    $this->deleteJson(CATALOG_API."/templates/{$platform->id}", ['reason' => 'Out of date for now'], $this->headers)->assertNoContent();

    expect($platform->refresh()->hidden_at)->not->toBeNull()
        ->and(Template::query()->visibleTo($workspace)->pluck('id')->all())->toBe([$theirs->id]);
    $this->getJson(CATALOG_API.'/templates?hidden=1', $this->headers)->assertOk()->assertJsonPath('data.0.id', $platform->id);

    $this->postJson(CATALOG_API."/templates/{$platform->id}/publish", ['reason' => 'Fixed it up'], $this->headers)->assertOk();
    expect($platform->refresh()->hidden_at)->toBeNull()
        ->and(Template::query()->whereNull('workspace_id')->count())->toBe(1);
});

it('lists workspaces\' custom nodes by state and switches one off for its workspace, audited', function (): void {
    $workspace = Workspace::factory()->create();
    $category = NodeCategory::query()->create(['slug' => 'custom-x', 'name' => 'Custom']);
    $node = CustomNode::query()->create(['workspace_id' => $workspace->id, 'category_id' => $category->id, 'type' => 'custom_lookup', 'name' => 'Lookup', 'config_schema' => []]);
    CustomNode::query()->create(['workspace_id' => $workspace->id, 'category_id' => $category->id, 'type' => 'custom_old', 'name' => 'Old', 'config_schema' => [], 'is_active' => false]);

    $this->getJson(CATALOG_API.'/custom-nodes?active=1', $this->headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $node->id);

    $this->patchJson(CATALOG_API."/custom-nodes/{$node->id}", ['is_active' => false, 'reason' => 'Calls a blocked host'], $this->headers)->assertOk()->assertJsonPath('data.is_active', false);
    expect(SuperAdminAuditLog::query()->where('action', 'catalog.custom_node.updated')->count())->toBe(1);
    $this->getJson(CATALOG_API.'/custom-nodes?active=0', $this->headers)->assertOk()->assertJsonPath('data.total', 2);

    Passport::actingAs($workspace->owner);
    $this->getJson("/api/v1/workspaces/{$workspace->id}/nodes/custom")->assertOk()->assertJsonCount(0, 'data.nodes');
});

it('features or switches off many apps at once through their connectors', function (): void {
    syncSetup('connectors', 'node-categories');
    $ids = NodeCategory::query()->whereIn('slug', ['gmail', 'notion'])->pluck('id')->all();
    $states = fn (string $column): array => Connector::query()->whereIn('key', ['gmail', 'notion'])->pluck($column)->unique()->all();

    $this->postJson(CATALOG_API.'/app-categories/bulk', ['ids' => $ids, 'field' => 'featured', 'value' => true, 'reason' => 'Most used apps'], $this->headers)->assertOk()->assertJsonPath('data.updated', 2);
    $this->postJson(CATALOG_API.'/app-categories/bulk', ['ids' => $ids, 'field' => 'active', 'value' => false, 'reason' => 'Both are down'], $this->headers)->assertOk();

    expect($states('is_featured'))->toBe([true])->and($states('is_active'))->toBe([false]);
});
