<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Integrations\NodeContext;
use App\Enums\Runs\RunStatus;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\CreditTransaction;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->base}/agents", ['name' => 'Helper', 'instructions' => 'Help.'])->json('data.agent.id'));
    $this->postJson("{$this->base}/agents/{$this->agent->id}/versions")->assertCreated();
});

/**
 * Publish a workflow with one Agent step and run it.
 *
 * @param  array<string, mixed>  $config
 * @param  array<string, mixed>  $input
 */
function agentStepRun(object $test, array $config, array $input = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Ask', 'slug' => 'ask-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'ask', 'type' => 'agent', 'config' => ['agent_id' => $test->agent->id, ...$config]]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("{$test->base}/workflows/{$workflow->id}/runs", ['input' => $input])->assertStatus(202)->json('data.run.id'))->refresh();
}

/**
 * Get an Anthropic reply with the text.
 *
 * @return array<string, mixed>
 */
function agentNodeReply(string $text): array
{
    return ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x', 'content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
}

it("asks the agent the run input's message when the step has no prompt", function (): void {
    RuntimeAgent::fake(['ok']);

    $run = agentStepRun($this, [], ['message' => 'hello from input']);

    expect($run->status)->toBe(RunStatus::Completed);
    RuntimeAgent::assertPrompted('hello from input');
});

it('charges an agent step its surcharge on top of the base credit', function (): void {
    RuntimeAgent::fake(['ok']);

    agentStepRun($this, ['prompt' => 'hi']);

    expect(CreditTransaction::query()->where('source_id', NodeRun::query()->sole()->id)->sole()->credits)->toBe(4);
});

it('carries on a conversation from an earlier agent step instead of starting a new one', function (): void {
    RuntimeAgent::fake(['first reply', 'second reply']);

    $conversationId = agentStepRun($this, ['prompt' => 'first message'])->output['ask']['conversation_id'];
    $second = agentStepRun($this, ['prompt' => 'second message', 'previous_conversation_id' => $conversationId]);

    expect($second->output['ask'])->toBe(['text' => 'second reply', 'conversation_id' => $conversationId])
        ->and(AgentConversation::query()->count())->toBe(1);
});

it("routes a task only among the workspace's agents, and fails when none fits the model's pick", function (): void {
    Agent::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Elsewhere', 'slug' => 'elsewhere', 'description' => 'Another workspace']);
    Http::fakeSequence('api.anthropic.com/*')->push(agentNodeReply('{"choice": 1, "confidence": 0.9, "reason": "Fits."}'))->push(agentNodeReply('{"choice": 5}'));
    $route = fn (): array => resolve(NodeRegistry::class)->resolve('ai_route_to_agent')->execute(new NodeContext($this->workspace->id, $this->workspace->owner_id, (string) Str::uuid()), ['task' => 'Help me', 'model_catalog_slug' => 'personal-assistant']);

    expect($route())->toMatchArray(['agent_id' => $this->agent->id, 'agent_name' => 'Helper'])
        ->and($route)->toThrow(RuntimeException::class, 'did not pick one of the agents');
    Http::assertNotSent(fn (Request $request): bool => str_contains((string) json_encode($request->data()), 'Elsewhere'));
});

it('fails routing when the workspace has no agents', function (): void {
    $empty = Workspace::factory()->create();

    expect(fn (): array => resolve(NodeRegistry::class)->resolve('ai_route_to_agent')->execute(new NodeContext($empty->id, $empty->owner_id, (string) Str::uuid()), ['task' => 'Help me', 'model_catalog_slug' => 'personal-assistant']))
        ->toThrow(RuntimeException::class, 'no agents to choose from');
});

it('starts no agent outside a Playbook run', function (): void {
    $ask = fn (): array => resolve(NodeRegistry::class)->resolve('agent')->execute(new NodeContext($this->workspace->id, $this->workspace->owner_id), ['agent_id' => $this->agent->id, 'prompt' => 'hi']);

    expect($ask)->toThrow(RuntimeException::class, 'only works inside a Playbook')
        ->and(AgentConversation::query()->count())->toBe(0);
});
