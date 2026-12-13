<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use App\Models\Templates\Template;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

it('publishes a workspace template for everyone and withdraws it', function (): void {
    $workspace = Workspace::factory()->create();
    $template = Template::query()->create(['workspace_id' => $workspace->id, 'type' => 'workflow', 'name' => 'Lead intake', 'slug' => 'lead-intake', 'content' => ['nodes' => []]]);

    $id = $this->postJson(CATALOG_API."/templates/{$template->id}/publish", ['reason' => 'Great starter for sales'], $this->headers)->assertCreated()->json('data.id');
    $this->getJson(CATALOG_API.'/templates?type=workflow', $this->headers)->assertOk()->assertJsonPath('data.0.id', $id);
    $this->patchJson(CATALOG_API."/templates/{$id}", ['is_featured' => true], $this->headers)->assertOk()->assertJsonPath('data.is_featured', true);

    $this->deleteJson(CATALOG_API."/templates/{$id}", ['reason' => 'Replaced by a better one'], $this->headers)->assertNoContent();
    expect(Template::query()->whereNull('workspace_id')->count())->toBe(0);
});

it('keeps the catalogue from finance', function (): void {
    $finance = superAdmin(SuperAdminRole::Finance);

    $this->getJson(CATALOG_API.'/connectors', superAdminHeaders($finance))->assertForbidden();
});
