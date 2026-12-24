<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Integrations\NodeContext;
use App\Enums\Agents\ConversationSource;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Jobs\Agents\SettleAgentStepJob;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Runtime\Turn;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->base}/agents", ['name' => 'Refunds', 'description' => 'Handles refund requests', 'instructions' => 'Decide refunds.'])->json('data.agent.id'));
    $this->postJson("{$this->base}/agents/{$this->agent->id}/versions")->assertCreated();
});

/** Publish a workflow that asks the agent and starts a run of it. */
function askAgentFlow(object $test, array $extra = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Ask', 'slug' => 'ask-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'ask', 'type' => 'agent', 'config' => ['agent_id' => $test->agent->id, 'prompt' => '{{ input.question }}', ...$extra]]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("{$test->base}/workflows/{$workflow->id}/runs", ['input' => ['question' => 'Refund order A1?']])->assertStatus(202)->json('data.run.id'));
}

it('asks an agent from a workflow and carries on with its reply in a conversation of its own', function (): void {
    RuntimeAgent::fake(['Refund approved for A1.']);

    $run = askAgentFlow($this)->refresh();

    $conversation = AgentConversation::query()->sole();
    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['ask'])->toBe(['text' => 'Refund approved for A1.', 'conversation_id' => $conversation->id])
        ->and($conversation->source)->toBe(ConversationSource::Workflow)
        ->and(NodeRun::query()->sole()->usage)->toBeNull();
});

it('waits while the agent works in its own job, then carries on with the reply', function (): void {
    Bus::fake([RunTurnJob::class]);
    RuntimeAgent::fake(['Refund approved for A1.']);

    $run = askAgentFlow($this);
    $step = NodeRun::query()->sole();
    expect($step->status)->toBe(NodeRunStatus::AwaitingCallback)->and($run->refresh()->status)->not->toBe(RunStatus::Completed);

    app()->call([new RunTurnJob((string) $step->output['awaiting_turn_id']), 'handle']);

    expect($step->refresh()->status)->toBe(NodeRunStatus::Completed)
        ->and($step->output['text'])->toBe('Refund approved for A1.')
        ->and($run->refresh()->status)->toBe(RunStatus::Completed);
});

it('fails the step when the agent cannot answer, and refuses an agent from another workspace', function (): void {
    Bus::fake([RunTurnJob::class]);
    $run = askAgentFlow($this);
    $step = NodeRun::query()->sole();
    Turn::query()->whereKey($step->output['awaiting_turn_id'])->update(['status' => 'failed', 'error' => 'The model was unavailable.']);

    app()->call([new SettleAgentStepJob((string) $step->output['awaiting_turn_id']), 'handle']);

    expect($step->refresh()->status)->toBe(NodeRunStatus::Failed)->and($step->error)->toContain('The model was unavailable.')
        ->and($run->refresh()->status)->toBe(RunStatus::Failed);

    $outsider = Agent::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Other', 'slug' => 'other']);
    $this->agent = $outsider;
    $other = askAgentFlow($this)->refresh();
    expect($other->status)->toBe(RunStatus::Failed);
});

it('keeps the step waiting while the agent waits on an approval, then carries on with the reply after the decision', function (): void {
    Bus::fake([RunTurnJob::class]);
    $run = askAgentFlow($this);
    $step = NodeRun::query()->sole();
    $paused = Turn::query()->findOrFail($step->output['awaiting_turn_id']);
    $paused->update(['status' => TurnStatus::AwaitingApproval]);

    event(new TurnFinished($paused->refresh()));

    expect($step->refresh()->status)->toBe(NodeRunStatus::AwaitingCallback);

    RuntimeAgent::fake(['Refund sent for A1.']);
    $continued = resolve(TurnLoop::class)->continueAfterDecisions($paused, 'Decisions on the actions you asked to take: approved and done.');
    app()->call([new RunTurnJob((string) $continued?->id), 'handle']);

    expect($step->refresh()->status)->toBe(NodeRunStatus::Completed)
        ->and($step->output['text'])->toBe('Refund sent for A1.')
        ->and($run->refresh()->status)->toBe(RunStatus::Completed);
});

it('routes a task to the agent whose purpose fits, and lists agents and workflows to pick from', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response(['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x', 'content' => [['type' => 'text', 'text' => '{"choice": 1, "confidence": 0.9, "reason": "It is about a refund."}']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])]);
    $node = resolve(NodeRegistry::class)->resolve('ai_route_to_agent');

    expect($node->execute(new NodeContext($this->workspace->id, $this->workspace->owner_id, (string) Str::uuid()), ['task' => 'I want my money back', 'model_catalog_slug' => 'personal-assistant']))
        ->toMatchArray(['agent_id' => $this->agent->id, 'agent_name' => 'Refunds', 'confidence' => 0.9]);

    $this->postJson("{$this->base}/nodes/options", ['type' => 'agent', 'field' => 'agent_id'])->assertOk()->assertJsonPath('data.options.0.value', $this->agent->id);
    $this->postJson("{$this->base}/nodes/options", ['type' => 'subflow', 'field' => 'workflow_id'])->assertOk()->assertJsonCount(0, 'data.options');
});

it('stops the agent\'s turn when the run waiting on it is cancelled or the step times out', function (): void {
    Bus::fake([RunTurnJob::class]);

    $run = askAgentFlow($this);
    $step = $run->nodeRuns()->where('key', 'ask')->sole();
    $this->postJson("{$this->base}/runs/{$run->id}/cancel")->assertOk();

    expect(Turn::query()->findOrFail($step->output['awaiting_turn_id'])->status)->toBe(TurnStatus::Cancelled);

    $timedOut = askAgentFlow($this);
    $waiting = $timedOut->nodeRuns()->where('key', 'ask')->sole();
    $waiting->forceFill(['callback_expires_at' => now()->subMinute()])->save();
    $this->artisan('workflows:expire-waits')->assertSuccessful();

    expect($waiting->refresh()->status)->toBe(NodeRunStatus::Failed)
        ->and(Turn::query()->findOrFail($waiting->output['awaiting_turn_id'])->status)->toBe(TurnStatus::Cancelled);
});

it('stops the turn that carried on after an approval when the run is cancelled', function (): void {
    Bus::fake([RunTurnJob::class]);
    $run = askAgentFlow($this);
    $paused = Turn::query()->findOrFail(NodeRun::query()->sole()->output['awaiting_turn_id']);
    $paused->update(['status' => TurnStatus::AwaitingApproval]);
    $continued = resolve(TurnLoop::class)->continueAfterDecisions($paused, 'Decisions on the actions you asked to take: approved and done.');

    $this->postJson("{$this->base}/runs/{$run->id}/cancel")->assertOk();

    expect($continued?->refresh()->status)->toBe(TurnStatus::Cancelled);
});
