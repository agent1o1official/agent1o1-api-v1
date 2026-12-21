<?php

declare(strict_types=1);

use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Pins', 'slug' => 'pins']);
    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [['key' => 'a', 'type' => 'transform', 'config' => ['mapping' => []]]], 'edges' => []]);
    $this->url = "/api/v1/workspaces/{$this->workspace->id}/workflows/{$this->workflow->id}/nodes";
    Passport::actingAs($this->workspace->owner);
});

/** Get the workflow's only step. */
function pinnedStep(Workflow $workflow): WorkflowNode
{
    return $workflow->nodes()->sole();
}

it('pins typed-in data onto a step, leaving changes to publish', function (): void {
    $this->workflow->forceFill(['has_unpublished_changes' => false])->save();

    $this->postJson("{$this->url}/".pinnedStep($this->workflow)->id.'/pin', ['data' => ['greeting' => 'hi']])
        ->assertOk()
        ->assertJsonPath('data.node.pinned_data', ['greeting' => 'hi']);

    expect($this->workflow->refresh()->has_unpublished_changes)->toBeTrue();
});

it('pins the output of an earlier run of the step', function (): void {
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => $this->workflow->id, 'workflow_id' => $this->workflow->id]);
    $nodeRun = $run->nodeRuns()->create(['key' => 'a', 'type' => 'transform', 'status' => NodeRunStatus::Completed, 'output' => ['from' => 'run']]);

    $this->postJson("{$this->url}/".pinnedStep($this->workflow)->id.'/pin', ['node_run_id' => $nodeRun->id])
        ->assertOk()
        ->assertJsonPath('data.node.pinned_data', ['from' => 'run']);
});

it('keeps pinned data across a save while the step keeps its type, and unpins it', function (): void {
    pinnedStep($this->workflow)->forceFill(['pinned_data' => ['x' => 1], 'pinned_at' => now(), 'pinned_by' => $this->workspace->owner_id])->save();

    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [['key' => 'a', 'type' => 'transform', 'config' => ['mapping' => ['y' => 'input.z']]]], 'edges' => []]);

    expect(pinnedStep($this->workflow)->pinned_data)->toBe(['x' => 1]);

    $this->deleteJson("{$this->url}/".pinnedStep($this->workflow)->id.'/pin')->assertOk();

    expect(pinnedStep($this->workflow)->pinned_data)->toBeNull();
});

it('drops pinned data across a save when the step changes type', function (): void {
    pinnedStep($this->workflow)->forceFill(['pinned_data' => ['x' => 1], 'pinned_at' => now()])->save();

    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [['key' => 'a', 'type' => 'run_code', 'config' => ['operations' => []]]], 'edges' => []]);

    expect(pinnedStep($this->workflow)->pinned_data)->toBeNull();
});
