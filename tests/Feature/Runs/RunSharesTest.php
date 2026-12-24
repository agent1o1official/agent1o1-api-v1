<?php

declare(strict_types=1);

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunSharePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create(['name' => 'Acme']);
    $this->run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Completed, 'input' => ['email' => 'secret@example.com'], 'output' => ['summary' => str_repeat('a', RunSharePresenter::MAX_STRING_LENGTH + 5), 'file' => ['content_base64' => 'QUJD', 'filename' => 'report.pdf', 'size' => 3]], 'error' => 'internal trace', 'started_at' => now()->subSecond(), 'finished_at' => now()]);
    $this->run->nodeRuns()->create(['key' => 'fetch_rows', 'type' => 'no_such_node', 'status' => NodeRunStatus::Completed, 'output' => ['token' => 'x']]);
    $this->url = "/api/v1/workspaces/{$this->workspace->id}/runs/{$this->run->id}/share";
    Passport::actingAs($this->workspace->owner);
});

/** Get the token of the run's link. */
function shareToken(Run $run): string
{
    return RunShare::query()->where('run_id', $run->id)->sole()->getAttribute('token');
}

it('shares a run showing only what the link allows, and counts views', function (): void {
    $this->putJson($this->url, ['show_branding' => false])
        ->assertOk()
        ->assertJsonPath('data.share.active', true)
        ->assertJsonPath('data.share.show_input', false)
        ->assertJsonPath('data.share.show_branding', true);

    $token = shareToken($this->run);

    $this->getJson("/api/v1/s/{$token}")
        ->assertOk()
        ->assertJsonPath('data.run.title', 'Workflow run')
        ->assertJsonPath('data.run.workspace_name', 'Acme')
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.input', null)
        ->assertJsonPath('data.run.output_truncated', true)
        ->assertJsonPath('data.run.output.file', ['file' => true, 'filename' => 'report.pdf', 'size' => 3])
        ->assertJsonPath('data.run.steps.0', ['name' => 'Fetch Rows', 'type' => 'no_such_node', 'status' => 'completed', 'duration_ms' => null])
        ->assertJsonPath('data.run.branding.show', true)
        ->assertJsonMissing(['error' => 'internal trace']);

    $this->getJson("/api/v1/s/{$token}/meta")->assertOk()->assertJsonPath('data.meta.noindex', true);

    expect(RunShare::query()->sole()->view_count)->toBe(1)
        ->and(AuditLog::query()->where('action', AuditAction::RunShared)->count())->toBe(1);
});

it('lets a plan with remove branding hide the badge', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['remove_branding' => true]]);

    $this->putJson($this->url, ['show_branding' => false, 'show_input' => true])->assertOk()->assertJsonPath('data.share.show_branding', false);

    $this->getJson('/api/v1/s/'.shareToken($this->run))
        ->assertJsonPath('data.run.branding', ['show' => false, 'url' => null])
        ->assertJsonPath('data.run.input.email', 'secret@example.com');
});

it('kills the old link on revoke and gives a fresh token on reshare', function (): void {
    $this->putJson($this->url)->assertOk();
    $old = shareToken($this->run);

    $this->deleteJson($this->url)->assertOk()->assertJsonPath('data.share.active', false)->assertJsonPath('data.share.url', null);
    $this->getJson("/api/v1/s/{$old}")->assertNotFound();

    $this->putJson($this->url, ['expires_in_days' => 7])->assertOk()->assertJsonPath('data.share.active', true);
    $new = shareToken($this->run);

    expect($new)->not->toBe($old);

    $this->travel(8)->days();
    $this->getJson("/api/v1/s/{$new}")->assertNotFound();
    $this->getJson('/api/v1/s/short')->assertNotFound();
});

it('refuses a child run and viewers changing the link', function (): void {
    $child = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'parent_run_id' => $this->run->id]);

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/runs/{$child->id}/share")->assertUnprocessable();

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);

    $this->getJson($this->url)->assertOk()->assertJsonPath('data.share', null)->assertJsonPath('data.can_share', true);
    $this->putJson($this->url)->assertForbidden();
});

it('shares an agent reply under the agent\'s name', function (): void {
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Researcher', 'slug' => 'researcher']);
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'agent_conversation', 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Completed, 'input' => ['question' => 'What is new?'], 'output' => ['reply' => 'Nothing yet.'], 'agent_context' => ['agent_id' => $agent->id]]);

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/runs/{$run->id}/share", ['show_input' => true])->assertOk();

    $this->getJson('/api/v1/s/'.shareToken($run))
        ->assertOk()
        ->assertJsonPath('data.run.kind', 'agent')
        ->assertJsonPath('data.run.title', 'Researcher')
        ->assertJsonPath('data.run.input', 'What is new?')
        ->assertJsonPath('data.run.output', 'Nothing yet.');
});

it('takes a link down while its workspace is suspended', function (): void {
    $this->putJson($this->url)->assertOk();
    $this->workspace->forceFill(['suspended_at' => now()])->save();

    $this->getJson('/api/v1/s/'.shareToken($this->run))->assertNotFound();
});
