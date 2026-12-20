<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

const CUSTOMERS_API = '/api/super-admin/v1';

beforeEach(function (): void {
    $this->owner = superAdmin();
    $this->headers = superAdminHeaders($this->owner);
    $this->workspace = Workspace::factory()->create(['name' => 'Acme Robots']);
    $this->customer = $this->workspace->owner;
    $this->run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => (string) Str::uuid7(), 'status' => RunStatus::Failed, 'error' => 'Gmail token expired', 'triggered_by' => $this->customer->id]);
});

it('finds users, workspaces and runs from one box, leaving out what a role may not see', function (): void {
    $this->getJson(CUSTOMERS_API.'/search?q=acme', $this->headers)->assertOk()->assertJsonPath('data.workspaces.0.id', $this->workspace->id);
    $this->getJson(CUSTOMERS_API.'/search?q='.substr($this->run->id, 0, 10), $this->headers)->assertOk()->assertJsonPath('data.runs.0.id', $this->run->id);

    config(['super_admin_roles.roles.finance' => ['users.view', 'workspaces.view']]);
    $finance = superAdmin(SuperAdminRole::Finance);
    $this->getJson(CUSTOMERS_API.'/search?q=acme', superAdminHeaders($finance))->assertOk()->assertJsonPath('data.skipped', ['runs']);
});

it('suspends a user, signing them out, and restores them, both audited', function (): void {
    Passport::actingAs($this->customer);

    $this->postJson(CUSTOMERS_API."/users/{$this->customer->id}/suspend", ['reason' => 'Chargeback fraud reported'], $this->headers)->assertOk()->assertJsonPath('data.suspended_reason', 'Chargeback fraud reported');
    expect($this->customer->refresh()->isSuspended())->toBeTrue();

    $this->postJson(CUSTOMERS_API."/users/{$this->customer->id}/unsuspend", ['reason' => 'Bank confirmed it was fine'], $this->headers)->assertOk();
    expect(SuperAdminAuditLog::query()->whereIn('action', ['users.suspended', 'users.unsuspended'])->count())->toBe(2);
});

it('suspends a workspace so its members are refused', function (): void {
    $this->postJson(CUSTOMERS_API."/workspaces/{$this->workspace->id}/suspend", ['reason' => 'Sending spam through Gmail'], $this->headers)->assertOk();

    Passport::actingAs($this->customer);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/runs")->assertForbidden();
});

it('never removes the workspace owner', function (): void {
    $owner = $this->workspace->members()->where('user_id', $this->customer->id)->firstOrFail();

    $this->deleteJson(CUSTOMERS_API."/workspaces/{$this->workspace->id}/members/{$owner->id}", stepUp($this->owner), $this->headers)->assertStatus(409);
});

it('removes a member into the workspace audit log and moves them out of it', function (): void {
    $user = User::factory()->create();
    $member = $this->workspace->members()->create(['user_id' => $user->id, 'role' => Role::Member, 'joined_at' => now()]);
    $user->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $this->deleteJson(CUSTOMERS_API."/workspaces/{$this->workspace->id}/members/{$member->id}", stepUp($this->owner, ['reason' => 'Asked to leave']), $this->headers)->assertSuccessful();

    expect($user->refresh()->current_workspace_id)->toBeNull()
        ->and(AuditLog::query()->where('workspace_id', $this->workspace->id)->where('action', AuditAction::MemberRemoved)->exists())->toBeTrue();
});

it('lists runs with filters, cancels one still going, and sums failures', function (): void {
    $running = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => (string) Str::uuid7(), 'status' => RunStatus::Running]);

    $this->getJson(CUSTOMERS_API.'/runs?status=failed', $this->headers)->assertOk()->assertJsonCount(1, 'data');
    $this->postJson(CUSTOMERS_API."/runs/{$running->id}/cancel", ['reason' => 'Stuck in a loop for hours'], $this->headers)->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson(CUSTOMERS_API."/runs/{$this->run->id}/cancel", ['reason' => 'Stuck in a loop for hours'], $this->headers)->assertStatus(409);

    $this->getJson(CUSTOMERS_API.'/runs/failures/summary', $this->headers)->assertOk()->assertJsonPath('data.errors.0.message', 'Gmail token expired');
});

it('keeps notes and tags on a customer and shows them in the overview and timeline', function (): void {
    $base = CUSTOMERS_API."/customers/workspace/{$this->workspace->id}";

    $this->postJson("{$base}/notes", ['body' => 'Asked for an invoice in INR.'], $this->headers)->assertCreated();
    $this->putJson("{$base}/tags", ['tags' => ['VIP ', 'at-risk', 'vip']], $this->headers)->assertOk()->assertJsonPath('data.tags', ['at-risk', 'vip']);

    $this->getJson("{$base}/overview", $this->headers)->assertOk()
        ->assertJsonPath('data.tags', ['at-risk', 'vip'])->assertJsonPath('data.notes_count', 1)
        ->assertJsonPath('data.runs.last_7_days', 1)->assertJsonPath('data.last_admin_action.action', 'customers.tags_changed');

    $types = collect($this->getJson("{$base}/timeline", $this->headers)->assertOk()->json('data.events'))->pluck('type')->unique()->values()->all();
    expect($types)->toContain('run', 'admin');

    $this->getJson(CUSTOMERS_API.'/workspaces?tag=vip', $this->headers)->assertOk()->assertJsonCount(1, 'data');
});

it('keeps notes to roles that may annotate and customers to roles that may view', function (): void {
    $viewer = superAdmin(SuperAdminRole::Viewer);
    $headers = superAdminHeaders($viewer);

    $this->postJson(CUSTOMERS_API."/customers/user/{$this->customer->id}/notes", ['body' => 'hello'], $headers)->assertForbidden();
    $this->getJson(CUSTOMERS_API."/customers/user/{$this->customer->id}/overview", $headers)->assertOk();
    $this->postJson(CUSTOMERS_API."/users/{$this->customer->id}/suspend", ['reason' => 'Viewers cannot do this'], $headers)->assertForbidden();
});

it('counts the platform for the dashboard', function (): void {
    User::factory()->create();

    $this->getJson(CUSTOMERS_API.'/stats/overview', $this->headers)->assertOk()->assertJsonPath('data.runs.by_status.failed', 1);
    $this->getJson(CUSTOMERS_API.'/stats/timeseries?metric=runs', $this->headers)->assertOk()->assertJsonCount(30, 'data.series');
});
