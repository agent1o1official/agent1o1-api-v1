<?php

declare(strict_types=1);

use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| What each role may do
|--------------------------------------------------------------------------
|
| Each list is what the role adds to the one below it. Moving a permission
| to another role changes who can do it, so it should fail here first and
| be changed on purpose.
|
*/

it('grants each role exactly its own permissions and everything below it', function (Role $role, array $added, ?Role $below): void {
    $expected = [...($below?->permissions() ?? []), ...$added];

    expect(array_map(fn (Permission $permission): string => $permission->value, $role->permissions()))->toEqualCanonicalizing(array_map(fn (Permission $permission): string => $permission->value, $expected));

    foreach (Permission::cases() as $permission) {
        expect($role->has($permission))->toBe(in_array($permission, $expected, true), "{$role->value} and {$permission->value}");
    }
})->with([
    'viewer' => [Role::Viewer, [
        Permission::WorkspaceView, Permission::MemberView, Permission::InvitationView, Permission::WorkflowView,
        Permission::PageView, Permission::NodeView, Permission::AgentView, Permission::ConnectorView,
        Permission::AiCredentialView, Permission::SecretView, Permission::ArtifactView, Permission::RunView,
        Permission::TriggerView, Permission::ApiKeyView, Permission::BillingView, Permission::NotificationChannelView,
        Permission::ChannelView, Permission::TemplateView,
    ], null],
    'member' => [Role::Member, [
        Permission::AgentChat, Permission::AssistantUse, Permission::AiCredentialUsePersonal,
        Permission::WorkflowTrigger, Permission::RunTrigger,
    ], Role::Viewer],
    'editor' => [Role::Editor, [
        Permission::WorkflowManage, Permission::WorkflowPublish, Permission::WorkflowVersion, Permission::WorkflowBuilderUse,
        Permission::PageManage, Permission::NodeManage, Permission::AgentManage, Permission::AgentSkillManage,
        Permission::AgentApprove, Permission::ArtifactManage, Permission::RunShare, Permission::TriggerManage,
        Permission::TemplateManage,
    ], Role::Member],
    'admin' => [Role::Admin, [
        Permission::WorkspaceUpdate, Permission::MemberInvite, Permission::MemberUpdateRole, Permission::MemberRemove,
        Permission::ConnectorManage, Permission::AiCredentialManage, Permission::SecretManage, Permission::ApiKeyManage,
        Permission::BillingManage, Permission::NotificationChannelManage, Permission::ChannelManage,
        Permission::AgentPolicyManage, Permission::AuditLogView, Permission::WorkflowApprovePublish,
    ], Role::Editor],
    'owner' => [Role::Owner, [Permission::WorkspaceDelete, Permission::WorkspaceTransfer], Role::Admin],
]);

it('gives every permission to some role', function (): void {
    expect(array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => ! Role::Owner->has($permission))))->toBe([]);
});

it('lets a member do only what their role allows', function (Role $role, bool $canView, bool $canUpdate): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs(workspaceMember($workspace, $role));

    $this->getJson("/api/v1/workspaces/{$workspace->id}")->assertStatus($canView ? 200 : 403);
    $this->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed'])->assertStatus($canUpdate ? 200 : 403);
})->with([
    'viewer' => [Role::Viewer, true, false],
    'member' => [Role::Member, true, false],
    'editor' => [Role::Editor, true, false],
    'admin' => [Role::Admin, true, true],
]);

it('answers allows() and isMember() from the role, and refuses strangers', function (): void {
    $workspace = Workspace::factory()->create();
    $editor = workspaceMember($workspace, Role::Editor);

    expect($workspace->allows($editor, Permission::WorkflowManage))->toBeTrue()
        ->and($workspace->allows($editor, Permission::BillingManage))->toBeFalse()
        ->and($workspace->allows($workspace->owner, Permission::WorkspaceDelete))->toBeTrue()
        ->and($workspace->allows(workspaceMember(Workspace::factory()->create(), Role::Admin), Permission::WorkspaceView))->toBeFalse()
        ->and($workspace->isMember($editor))->toBeTrue()
        ->and($workspace->isMember($workspace->owner))->toBeTrue()
        ->and($workspace->isMember(User::factory()->create()))->toBeFalse();
});

it('applies a role change and a removal on the next request, though roles are cached', function (): void {
    $workspace = Workspace::factory()->create();
    $member = workspaceMember($workspace, Role::Viewer);

    Passport::actingAs($member);
    $this->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed'])->assertForbidden();

    Passport::actingAs($workspace->owner);
    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$member->id}", ['role' => 'admin'])->assertNoContent();

    Passport::actingAs($member);
    $this->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed'])->assertOk();

    Passport::actingAs($workspace->owner);
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$member->id}")->assertNoContent();

    Passport::actingAs($member);
    $this->getJson("/api/v1/workspaces/{$workspace->id}")->assertForbidden();
});
