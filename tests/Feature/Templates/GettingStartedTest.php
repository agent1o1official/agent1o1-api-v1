<?php

declare(strict_types=1);

use App\Enums\Runs\RunStatus;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('ticks off what the workspace has really done, suggests templates for the member\'s work, and hides for one member', function (): void {
    syncSetup('template-collections');
    $workspace = Workspace::factory()->create();
    $workspace->owner->forceFill(['job_role' => 'finance'])->save();
    $url = "/api/v1/workspaces/{$workspace->id}/dashboard/getting-started";
    Passport::actingAs($workspace->owner);

    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.getting_started.completed', false)
        ->assertJsonCount(3, 'data.getting_started.templates')
        ->assertJsonPath('data.getting_started.templates.0.category', 'Finance & Accounting');

    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'A', 'slug' => 'a']);
    $run = Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $workflow->id, 'workflow_id' => $workflow->id, 'trigger_type' => 'node_test', 'status' => RunStatus::Completed]);
    Agent::query()->create(['workspace_id' => $workspace->id, 'name' => 'A', 'slug' => 'a']);
    $steps = fn (): array => array_column($this->getJson($url)->assertJsonCount(0, 'data.getting_started.templates')->json('data.getting_started.steps'), 'completed', 'key');
    expect($steps())->toBe(['run_playbook' => false, 'connect_app' => false, 'activate_trigger' => false, 'create_agent' => true, 'invite_teammate' => false]);
    $run->update(['trigger_type' => 'manual']);
    expect($steps()['run_playbook'])->toBeTrue();

    $teammate = User::factory()->create();
    $workspace->members()->create(['user_id' => $teammate->id, 'role' => 'editor', 'joined_at' => now()]);
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertJsonPath('data.getting_started.dismissed', true);
    Passport::actingAs($teammate);
    $this->getJson($url)->assertJsonPath('data.getting_started.dismissed', false);
});

it('gives the home screen in one request', function (): void {
    $workspace = Workspace::factory()->create();
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'A', 'slug' => 'a']);
    Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $workflow->id, 'workflow_id' => $workflow->id, 'trigger_type' => 'manual', 'status' => RunStatus::Running]);
    $url = "/api/v1/workspaces/{$workspace->id}/dashboard";
    Passport::actingAs($workspace->owner);

    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.runs.runs', 1)
        ->assertJsonPath('data.in_flight', 1)
        ->assertJsonPath('data.pending_approvals', 0)
        ->assertJsonPath('data.counts.workflows', 1)
        ->assertJsonPath('data.credits.available', 0)
        ->assertJsonPath('data.getting_started.dismissed', false)
        ->assertJsonCount(1, 'data.recent_runs')
        ->assertJsonPath('data.recent_runs.0.workflow_name', 'A');
    $this->getJson("{$url}?days=500")->assertUnprocessable();
});
