<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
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
