<?php

declare(strict_types=1);

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

it('records who changed what in the workspace', function (): void {
    $viewer = User::factory()->create();
    $workspace = Workspace::factory()->withMember($viewer, Role::Viewer)->create();
    Passport::actingAs($owner = $workspace->owner);

    $this->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed']);
    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}", ['role' => 'editor']);
    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'new@example.com', 'role' => 'viewer']);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-logs")
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.actor', $owner->email)
        ->assertJsonPath('data.1.action', 'member.role_changed')
        ->assertJsonPath('data.1.metadata', ['user_id' => $viewer->id, 'from' => 'viewer', 'to' => 'editor']);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-logs?action=workspace.updated")
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.metadata.changed', ['name']);
});

it('shows the audit trail to admins only', function (): void {
    $editor = User::factory()->create();
    $workspace = Workspace::factory()->withMember($editor, Role::Editor)->create();
    Passport::actingAs($editor);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-logs")->assertForbidden();
});

it('records changes to notification channels and AI settings', function (): void {
    app()->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $id = $this->postJson("/api/v1/workspaces/{$workspace->id}/notification-channels", ['type' => 'webhook', 'name' => 'Ops', 'config' => ['url' => 'https://hooks.example.com/a']])->assertCreated()->json('data.channel.id');
    $this->patchJson("/api/v1/workspaces/{$workspace->id}/notification-channels/{$id}", ['name' => 'Ops team'])->assertOk();
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/notification-channels/{$id}")->assertOk();
    $this->putJson("/api/v1/workspaces/{$workspace->id}/ai-key-policy", ['allow_personal_keys' => false])->assertOk();
    $this->putJson("/api/v1/workspaces/{$workspace->id}/model-settings", [])->assertOk();

    expect(AuditLog::query()->where('workspace_id', $workspace->id)->oldest('id')->pluck('action')->map->value->all())
        ->toBe(['notification_channel.created', 'notification_channel.updated', 'notification_channel.deleted', 'ai_key_policy.updated', 'model_settings.updated']);
});

it('includes the whole end day and reads offsets in the date filters', function (string $query): void {
    $workspace = Workspace::factory()->create();
    $this->travelTo('2026-03-10 08:00:00');
    resolve(RecordAuditEvent::class)->handle($workspace, AuditAction::WorkspaceUpdated);
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-logs?{$query}")->assertOk()->assertJsonPath('meta.total', 1);
})->with([
    'same day' => 'from=2026-03-10&to=2026-03-10',
    'offset' => 'from=2026-03-10T12:00:00%2B05:30&to=2026-03-10T14:00:00%2B05:30',
]);
