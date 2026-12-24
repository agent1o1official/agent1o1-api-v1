<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('creates a workspace owned by its creator and switches into it', function (): void {
    Passport::actingAs($user = User::factory()->create());

    $this->postJson('/api/v1/workspaces', ['name' => 'Acme Labs'])
        ->assertCreated()
        ->assertJsonPath('data.workspace.slug', 'acme-labs')
        ->assertJsonPath('data.workspace.role', 'owner')
        ->assertJsonPath('data.workspace.permissions', fn (array $permissions): bool => in_array('workspace.delete', $permissions, true));

    $this->postJson('/api/v1/workspaces', ['name' => 'Acme Labs'])->assertJsonPath('data.workspace.slug', 'acme-labs-1');

    expect($user->fresh()?->current_workspace_id)->toBe(Workspace::query()->where('slug', 'acme-labs-1')->value('id'));
});

it('lists only the workspaces the user belongs to', function (): void {
    $user = User::factory()->create();
    Workspace::factory()->create(['owner_id' => $user->id, 'name' => 'Mine']);
    Workspace::factory()->withMember($user, Role::Viewer)->create(['name' => 'Shared']);
    Workspace::factory()->create(['name' => 'Not mine']);
    Passport::actingAs($user);

    $this->getJson('/api/v1/workspaces')
        ->assertOk()
        ->assertJsonCount(2, 'data.workspaces')
        ->assertJsonPath('data.workspaces.1.role', 'viewer');
});

it('lists each workspace with its plan and how much is built in it', function (): void {
    syncSetup('plans');
    $workspace = Workspace::factory()->create();
    Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'A', 'slug' => 'a']);
    Passport::actingAs($workspace->owner);

    $this->getJson('/api/v1/workspaces')
        ->assertOk()
        ->assertJsonPath('data.workspaces.0.plan', ['name' => 'Free', 'slug' => 'free', 'is_default' => true])
        ->assertJsonPath('data.workspaces.0.workflows_count', 1)
        ->assertJsonPath('data.workspaces.0.agents_count', 0);
});

it('stores a timezone a browser reports by its old name under its current one', function (): void {
    Passport::actingAs(User::factory()->create());

    $id = $this->postJson('/api/v1/workspaces', ['name' => 'Acme', 'timezone' => 'Asia/Calcutta'])
        ->assertCreated()
        ->assertJsonPath('data.workspace.timezone', 'Asia/Kolkata')
        ->json('data.workspace.id');

    $this->patchJson("/api/v1/workspaces/{$id}", ['timezone' => 'Europe/Kiev'])
        ->assertOk()
        ->assertJsonPath('data.workspace.timezone', 'Europe/Kyiv');
});

it('keeps non-members out of a workspace', function (): void {
    Passport::actingAs(User::factory()->create());

    $this->getJson('/api/v1/workspaces/'.Workspace::factory()->create()->id)
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not a member of this workspace.');
});

it('keeps everyone out of a suspended workspace', function (): void {
    $workspace = Workspace::factory()->create(['suspended_at' => now()]);
    Passport::actingAs($workspace->owner);

    $this->getJson('/api/v1/workspaces/'.$workspace->id)->assertForbidden();
});

it('lets admins change settings and only the owner delete', function (Role $role, int $updateStatus, int $deleteStatus): void {
    $member = User::factory()->create();
    $workspace = Workspace::factory()->withMember($member, $role)->create();
    Passport::actingAs($member);

    $this->patchJson('/api/v1/workspaces/'.$workspace->id, ['name' => 'Renamed', 'timezone' => 'Asia/Kolkata'])->assertStatus($updateStatus);
    $this->deleteJson('/api/v1/workspaces/'.$workspace->id)->assertStatus($deleteStatus);
})->with([
    'admin' => [Role::Admin, 200, 403],
    'editor' => [Role::Editor, 403, 403],
]);

it('deletes the workspace for its owner and moves people out of it', function (): void {
    $workspace = Workspace::factory()->create();
    $owner = $workspace->owner;
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();
    Passport::actingAs($owner);

    $this->deleteJson('/api/v1/workspaces/'.$workspace->id)->assertNoContent();

    expect($workspace->fresh()?->trashed())->toBeTrue()
        ->and($owner->fresh()?->current_workspace_id)->toBeNull();
});

it('switches only into workspaces the user belongs to', function (): void {
    $user = User::factory()->create();
    $shared = Workspace::factory()->withMember($user, Role::Member)->create();
    $other = Workspace::factory()->create();
    Passport::actingAs($user);

    $this->postJson('/api/v1/user/switch-workspace', ['workspace_id' => $shared->id])
        ->assertOk()
        ->assertJsonPath('data.user.current_workspace_id', $shared->id);

    $this->postJson('/api/v1/user/switch-workspace', ['workspace_id' => $other->id])->assertForbidden();
});

it('revokes the API keys of a deleted workspace', function (): void {
    $workspace = Workspace::factory()->create();
    $workspace->apiKeys()->create(['name' => 'CI', 'hashed_key' => hash('sha256', 'key'), 'abilities' => []]);
    Passport::actingAs($workspace->owner);

    $this->deleteJson('/api/v1/workspaces/'.$workspace->id)->assertNoContent();

    expect($workspace->apiKeys()->count())->toBe(0);
});

it('keeps the slug of a long name short enough to store with a suffix', function (): void {
    Passport::actingAs(User::factory()->create());
    $name = str_repeat('a', 255);

    $this->postJson('/api/v1/workspaces', ['name' => $name])->assertCreated()->assertJsonPath('data.workspace.slug', str_repeat('a', 200));
    $this->postJson('/api/v1/workspaces', ['name' => $name])->assertCreated()->assertJsonPath('data.workspace.slug', str_repeat('a', 200).'-1');
});

it('chooses a slug again when another workspace takes it first', function (): void {
    $taken = false;

    Workspace::creating(function (Workspace $workspace) use (&$taken): void {
        if (! $taken) {
            $taken = true;
            DB::table('workspaces')->insert(['id' => (string) Str::uuid7(), 'name' => 'Rival', 'slug' => $workspace->slug, 'owner_id' => $workspace->owner_id]);
        }
    });

    Passport::actingAs(User::factory()->create());

    $this->postJson('/api/v1/workspaces', ['name' => 'Acme'])->assertCreated();
});
