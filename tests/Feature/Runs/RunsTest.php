<?php

declare(strict_types=1);

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\NodeRunStateChanged;
use App\Events\Runs\RunCancelled;
use App\Events\Runs\RunStateChanged;
use App\Exceptions\Runs\RunBudgetExceeded;
use App\Models\Agents\Agent;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Plan;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('billing.node_costs', ['ask_ai' => 0]);
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/runs";
    Passport::actingAs($this->workspace->owner);
});

/** Start a workflow run in the workspace. */
function workflowRun(Workspace $workspace, array $attributes = []): Run
{
    return Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Running, 'started_at' => now(), ...$attributes]);
}

it('charges a step once when it first finishes, adding to the run total', function (): void {
    $run = workflowRun($this->workspace);
    $step = $run->nodeRuns()->create(['key' => 'ask', 'type' => 'ask_ai', 'status' => NodeRunStatus::Running, 'started_at' => now()]);

    $step->update(['status' => NodeRunStatus::Completed, 'finished_at' => now(), 'usage' => ['input_tokens' => 4000, 'output_tokens' => 1000, 'provider' => 'anthropic', 'model' => 'claude-x', 'own_key' => false]]);
    $step->update(['output' => ['text' => 'Again']]);
    $own = $run->nodeRuns()->create(['key' => 'own', 'type' => 'ask_ai', 'status' => NodeRunStatus::Running, 'started_at' => now()]);
    $own->update(['status' => NodeRunStatus::Completed, 'finished_at' => now(), 'usage' => ['input_tokens' => 4000, 'output_tokens' => 1000, 'provider' => 'anthropic', 'model' => 'claude-x', 'own_key' => true]]);

    $charge = CreditTransaction::query()->where('source_id', $step->id)->sole();

    expect($charge->credits)->toBeGreaterThan(1)
        ->and($charge->reason)->toBe("Node 'ask' (ask_ai)")
        ->and(CreditTransaction::query()->where('source_id', $own->id)->sole()->credits)->toBe(1)
        ->and($run->refresh()->credits_accrued)->toBe($charge->credits + 1)
        ->and($run->creditsCharged())->toBe($charge->credits + 1);
});

it('stops a run at its plan credits per run', function (): void {
    config()->set('billing.guardrails.enabled', true);
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_run_credits' => 10]]);
    $run = workflowRun($this->workspace);

    resolve(RunBudget::class)->assertWithin($run);
    Run::query()->whereKey($run->id)->update(['credits_accrued' => 10]);

    expect(fn () => resolve(RunBudget::class)->assertWithin($run))->toThrow(RunBudgetExceeded::class, 'limit of 10 per run');
});

it('cancels a run from the top, with its steps and child runs, once', function (): void {
    Event::fake([RunCancelled::class]);
    $run = workflowRun($this->workspace);
    $step = $run->nodeRuns()->create(['key' => 'loop', 'type' => 'loop', 'status' => NodeRunStatus::Running, 'started_at' => now()]);
    $child = workflowRun($this->workspace, ['parent_run_id' => $run->id, 'parent_node_id' => $step->id]);
    $childStep = $child->nodeRuns()->create(['key' => 'wait', 'type' => 'wait', 'status' => NodeRunStatus::AwaitingCallback, 'callback_token' => 'tok']);

    $this->postJson("{$this->base}/{$child->id}/cancel")->assertOk()->assertJsonPath('data.run.status', 'cancelled');

    expect($run->refresh()->status)->toBe(RunStatus::Cancelled)
        ->and($step->refresh()->status)->toBe(NodeRunStatus::Cancelled)
        ->and($childStep->refresh()->only(['callback_token']))->toBe(['callback_token' => null]);
    Event::assertDispatchedTimes(RunCancelled::class, 2);

    $this->postJson("{$this->base}/{$run->id}/cancel")->assertStatus(409);
});

it('lists runs with filters, shows one with its steps and cost, and broadcasts their changes', function (): void {
    Event::fake([RunStateChanged::class, NodeRunStateChanged::class]);
    $waiting = workflowRun($this->workspace, ['workflow_id' => (string) Str::uuid()]);
    $waiting->nodeRuns()->create(['key' => 'approve', 'type' => 'human_approval', 'status' => NodeRunStatus::AwaitingApproval]);
    $done = workflowRun($this->workspace, ['status' => RunStatus::Completed, 'finished_at' => now()]);
    $step = $done->nodeRuns()->create(['key' => 'ask', 'type' => 'ask_ai', 'status' => NodeRunStatus::Running, 'started_at' => now()]);
    $step->update(['status' => NodeRunStatus::Completed, 'finished_at' => now(), 'usage' => ['input_tokens' => 10, 'output_tokens' => 10, 'provider' => 'anthropic', 'model' => 'claude-x']]);
    AiCallEvent::query()->create(['occurred_at' => now(), 'workspace_id' => $this->workspace->id, 'run_id' => $done->id, 'feature' => 'workflow_step', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude-x', 'status' => 'ok', 'input_tokens' => 10, 'output_tokens' => 10, 'price_status' => 'verified']);
    workflowRun(Workspace::factory()->create());
    $charged = CreditTransaction::query()->where('source_id', $step->id)->sole()->credits;

    $this->getJson("{$this->base}?status=awaiting_approval")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $waiting->id);
    $this->getJson("{$this->base}?workflow_id={$waiting->workflow_id}")->assertJsonCount(1, 'data');
    $this->getJson($this->base)->assertJsonCount(2, 'data');
    $this->getJson("{$this->base}/{$done->id}")->assertOk()->assertJsonPath('data.run.node_runs.0.key', 'ask')->assertJsonPath('data.run.total_credits_used', $charged);
    $this->getJson("{$this->base}/{$done->id}/node-runs/{$step->id}")->assertOk()->assertJsonPath('data.node_run.usage.input_tokens', 10);
    ModelCatalog::query()->create(['slug' => 'smart', 'display_name' => 'Smart', 'brand' => 'anthropic', 'is_active' => true])->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->getJson("{$this->base}/{$done->id}/cost")->assertOk()
        ->assertJsonPath('data.charged_credits', $charged)
        ->assertJsonPath('data.steps.0.charged', true)
        ->assertJsonPath('data.models.0', ['model' => 'Smart', 'source' => 'Anthropic', 'own_key' => false, 'calls' => 1, 'input_tokens' => 10, 'output_tokens' => 10]);

    Event::assertDispatched(RunStateChanged::class, fn (RunStateChanged $event): bool => $event->run['id'] === $done->id && $event->broadcastOn()[1]->name === "private-workspaces.{$this->workspace->id}.runs.{$done->id}");
    Event::assertDispatched(NodeRunStateChanged::class, fn (NodeRunStateChanged $event): bool => $event->nodeRun['status'] === 'completed');
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/runs/".NodeRun::query()->value('run_id').'/node-runs/'.Str::uuid())->assertNotFound();
});

it('lists the runs an agent did, and names their workflow and agent even after those are deleted', function (): void {
    $model = ModelCatalog::query()->create(['slug' => 'helper-model', 'display_name' => 'Helper model', 'brand' => 'anthropic', 'is_active' => true]);
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Helper', 'slug' => 'helper', 'instructions' => 'Help.', 'model_catalog_id' => $model->id]);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Nightly', 'slug' => 'nightly']);
    $agentRun = workflowRun($this->workspace, ['runnable_type' => 'agent_conversation', 'agent_context' => ['agent_id' => $agent->id]]);
    workflowRun($this->workspace, ['workflow_id' => $workflow->id]);
    $agent->delete();
    $workflow->delete();

    $this->getJson("{$this->base}?agent_id={$agent->id}")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $agentRun->id)->assertJsonPath('data.0.agent.name', 'Helper')->assertJsonPath('data.0.agent_context.agent_id', $agent->id);
    $this->getJson("{$this->base}?runnable_type=workflow")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.workflow_name', 'Nightly');
    $this->getJson("{$this->base}/{$agentRun->id}")->assertOk()->assertJsonPath('data.run.agent.id', $agent->id);
    $this->getJson("{$this->base}?runnable_type=anything")->assertJsonValidationErrors('runnable_type');
});

it('finds runs by the name of their workflow or agent, or by id, within the workspace', function (): void {
    $model = ModelCatalog::query()->create(['slug' => 'helper-model', 'display_name' => 'Helper model', 'brand' => 'anthropic', 'is_active' => true]);
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Report helper', 'slug' => 'helper', 'instructions' => 'Help.', 'model_catalog_id' => $model->id]);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Nightly report', 'slug' => 'nightly']);
    $other = Workspace::factory()->create();
    $foreign = Workflow::query()->create(['workspace_id' => $other->id, 'name' => 'Their report', 'slug' => 'theirs']);
    $agentRun = workflowRun($this->workspace, ['runnable_type' => 'agent_conversation', 'agent_context' => ['agent_id' => $agent->id]]);
    $workflowRun = workflowRun($this->workspace, ['workflow_id' => $workflow->id]);
    $unrelated = workflowRun($this->workspace);
    $theirs = workflowRun($other, ['workflow_id' => $foreign->id]);

    $found = fn (string $search): array => collect($this->getJson("{$this->base}?".http_build_query(['search' => $search]))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($found('REPORT'))->toBe(collect([$agentRun->id, $workflowRun->id])->sort()->values()->all())
        ->and($found('nightly'))->toBe([$workflowRun->id])
        ->and($found($unrelated->id))->toBe([$unrelated->id])
        ->and($found($theirs->id))->toBe([])
        ->and($found('%'))->toBe([]);
    $this->getJson("{$this->base}?search=nightly&runnable_type=agent_conversation")->assertOk()->assertJsonCount(0, 'data');
});

it('names the runs a step started, and prices only the steps this run is charged for', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Nightly', 'slug' => 'nightly']);
    $run = workflowRun($this->workspace);
    $kept = $run->nodeRuns()->create(['key' => 'first', 'type' => 'string', 'status' => NodeRunStatus::Completed, 'carried_over' => true, 'started_at' => now(), 'finished_at' => now()]);
    $run->nodeRuns()->create(['key' => 'other', 'type' => 'string', 'status' => NodeRunStatus::Skipped, 'finished_at' => now()]);
    $step = $run->nodeRuns()->create(['key' => 'call', 'type' => 'subflow', 'status' => NodeRunStatus::Completed, 'started_at' => now(), 'finished_at' => now()]);
    workflowRun($this->workspace, ['workflow_id' => $workflow->id, 'parent_run_id' => $run->id, 'parent_node_id' => $step->id]);

    $this->getJson("{$this->base}/{$run->id}/node-runs/{$step->id}")->assertOk()
        ->assertJsonPath('data.node_run.child_runs.0.workflow_name', 'Nightly')
        ->assertJsonPath('data.node_run.carried_over', false);
    $this->getJson("{$this->base}/{$run->id}/node-runs/{$kept->id}")->assertOk()->assertJsonPath('data.node_run.carried_over', true);
    $this->getJson("{$this->base}/{$run->id}/cost")->assertOk()->assertJsonCount(1, 'data.steps')->assertJsonPath('data.steps.0.key', 'call')->assertJsonPath('data.credits', 1);

    $run->forceFill(['credits_accrued' => 3])->save();
    $this->getJson("{$this->base}/{$run->id}/cost")->assertOk()->assertJsonPath('data.lines.3.key', 'started_runs')->assertJsonPath('data.lines.3.credits', 3)->assertJsonPath('data.credits', 4);
});
