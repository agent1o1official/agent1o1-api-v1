<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Billing\Plan;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Save a graph to a workflow and publish it. */
function publishGraph(Workflow $workflow, array $nodes, array $edges): Workflow
{
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
    resolve(PublishWorkflow::class)->handle($workflow, publisher: $workflow->workspace->owner);

    return $workflow->refresh();
}

/** Make an empty workflow. */
function blankWorkflow(Workspace $workspace): Workflow
{
    return Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Edges', 'slug' => 'edges-'.Str::random(6)]);
}

it('runs from a filled-in form and returns its Output steps as the result', function (): void {
    $workflow = publishGraph(blankWorkflow($this->workspace), [
        ['key' => 'topic', 'type' => 'workflow_input', 'config' => ['name' => 'topic', 'required' => true, 'label' => 'Topic'], 'position' => ['x' => 0, 'y' => 0]],
        ['key' => 'tone', 'type' => 'workflow_input', 'config' => ['name' => 'tone', 'input_type' => 'select', 'options' => ['calm', 'loud'], 'default' => 'loud'], 'position' => ['x' => 0, 'y' => 100]],
        ['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ nodes.topic.value }} ({{ nodes.tone.value }})']],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'headline', 'value' => '{{ nodes.shout.result }}']],
    ], [['from' => 'topic', 'to' => 'shout'], ['from' => 'shout', 'to' => 'out']]);
    $url = "{$this->base}/workflows/{$workflow->id}/interface";

    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.interface.source', 'nodes')
        ->assertJsonPath('data.interface.fields.0.label', 'Topic')
        ->assertJsonPath('data.interface.fields.1.options.1.value', 'loud')
        ->assertJsonPath('data.interface.outputs.0.name', 'headline');

    $this->postJson("{$url}/runs", ['input' => []])->assertJsonValidationErrors(['input.topic' => 'The Topic field is required.']);
    $this->postJson("{$url}/runs", ['input' => ['topic' => 'ai', 'tone' => 'shy']])->assertJsonValidationErrors('input.tone');

    $id = $this->postJson("{$url}/runs", ['input' => ['topic' => 'ai']])->assertStatus(202)->json('data.run.id');

    expect(Run::query()->findOrFail($id)->output)->toBe(['headline' => 'AI (LOUD)']);

    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'workflow_input', 'config' => ['name' => 'x']], ['key' => 'b', 'type' => 'workflow_input', 'config' => ['name' => 'x']], ['key' => 'c', 'type' => 'workflow_output', 'config' => ['name' => 'bad name']]], 'edges' => []]);
    $this->postJson("{$this->base}/workflows/{$workflow->id}/versions")->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Another Input step is already named "x". Give each input its own name.'])
        ->assertJsonFragment(['message' => 'Choose what this output returns.']);
});

it('reads the form from the graph when no Input steps or declared fields exist', function (): void {
    $workflow = publishGraph(blankWorkflow($this->workspace), [['key' => 's', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => '{{ input.name }} {{ input.customer.email }}']]], []);
    $url = "{$this->base}/workflows/{$workflow->id}/interface";

    $this->getJson($url)->assertJsonPath('data.interface.source', 'derived')->assertJsonPath('data.interface.fields.0.key', 'customer')->assertJsonPath('data.interface.fields.0.type', 'json');

    $this->putJson($url, ['fields' => [['key' => 'name', 'type' => 'string', 'required' => true, 'default' => 'Ana']]])->assertOk()->assertJsonPath('data.interface.source', 'declared');
    $id = $this->postJson("{$url}/runs", ['input' => ['name' => 'Bo']])->assertStatus(202)->json('data.run.id');

    expect(Run::query()->findOrFail($id)->output['s']['result'])->toBe('Bo');

    $this->putJson($url, ['fields' => [['key' => 'full name', 'type' => 'string']]])->assertJsonValidationErrors(['fields.0.key' => 'An interface field key must start with a letter or underscore']);
    $this->putJson($url, ['fields' => []])->assertOk()->assertJsonPath('data.interface.source', 'derived');
});

it('turns trigger steps into triggers on publish, keeping the webhook URL and the breaker off switch', function (): void {
    $workflow = blankWorkflow($this->workspace);
    $graph = fn (array $hook = []): array => [
        ['key' => 'daily', 'type' => 'schedule_trigger', 'config' => ['cron' => '0 9 * * *']],
        ['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['response_mode' => 'wait', ...$hook]],
        ['key' => 'start', 'type' => 'manual_trigger', 'config' => []],
        ['key' => 'greet', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'from {{ nodes.hook.payload.name }}{{ nodes.daily.source }}']],
    ];
    $edges = [['from' => 'daily', 'to' => 'greet'], ['from' => 'hook', 'to' => 'greet'], ['from' => 'start', 'to' => 'greet']];

    publishGraph($workflow, $graph(), $edges);
    $triggers = Trigger::query()->where('target_id', $workflow->id)->get()->keyBy('trigger_node_key');

    expect($triggers->keys()->sort()->values()->all())->toBe(['daily', 'hook'])
        ->and($triggers['daily']->type)->toBe(TriggerType::Schedule)
        ->and($triggers['daily']->next_run_at)->not->toBeNull()
        ->and($triggers['hook']->token)->toHaveLength(64);

    $token = $triggers['hook']->token;
    $this->postJson("/api/hooks/{$token}", ['name' => 'ana'])->assertOk()->assertJsonPath('status', 'completed');

    $run = Run::query()->where('workflow_id', $workflow->id)->sole();
    expect($run->entry_node_key)->toBe('hook')
        ->and($run->trigger_type)->toBe('webhook')
        ->and($run->nodeRuns()->where('key', 'daily')->sole()->status)->toBe(NodeRunStatus::Skipped)
        ->and($run->output['greet']['result'])->toBe('FROM ANA')
        ->and($run->status)->toBe(RunStatus::Completed);

    $triggers['daily']->forceFill(['is_active' => false])->save();
    publishGraph($workflow, $graph(['activate' => true]), $edges);

    expect(Trigger::query()->where('trigger_node_key', 'hook')->sole()->token)->toBe($token)
        ->and(Trigger::query()->where('trigger_node_key', 'daily')->sole()->is_active)->toBeFalse();

    publishGraph($workflow, [...array_slice($graph(['activate' => false]), 1)], [['from' => 'hook', 'to' => 'greet'], ['from' => 'start', 'to' => 'greet']]);

    expect(Trigger::query()->where('target_id', $workflow->id)->pluck('trigger_node_key')->all())->toBe(['hook'])
        ->and(Trigger::query()->where('trigger_node_key', 'hook')->sole()->is_active)->toBeFalse();

    $this->postJson("{$this->base}/triggers", ['target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => 'webhook'])->assertCreated()->assertJsonPath('data.trigger.target_name', 'Edges');
});

it('switches a workflow\'s triggers off when it is trashed, brings the same ones back on restore, and drops them on a permanent delete', function (): void {
    $workflow = publishGraph(blankWorkflow($this->workspace), [
        ['key' => 'daily', 'type' => 'schedule_trigger', 'config' => ['cron' => '0 9 * * *']],
        ['key' => 'hook', 'type' => 'webhook_trigger', 'config' => []],
        ['key' => 'greet', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'hi']],
    ], [['from' => 'daily', 'to' => 'greet'], ['from' => 'hook', 'to' => 'greet']]);
    $triggers = fn (): int => Trigger::query()->where('target_id', $workflow->id)->count();
    $active = fn (): int => Trigger::query()->where('target_id', $workflow->id)->where('is_active', true)->count();
    $token = fn (): ?string => Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'hook')->sole()->token;
    Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'daily')->sole()->update(['is_active' => false]);
    Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => TriggerType::Schedule, 'config' => ['cron' => '0 9 * * *'], 'is_active' => true]);
    $address = $token();

    expect($triggers())->toBe(3)->and($active())->toBe(2);

    $this->deleteJson("{$this->base}/workflows/{$workflow->id}")->assertNoContent();
    expect($triggers())->toBe(3)->and($active())->toBe(0);

    $this->postJson("{$this->base}/workflows/{$workflow->id}/restore")->assertOk();
    expect($active())->toBe(2)
        ->and($token())->toBe($address)
        ->and(Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'daily')->sole()->is_active)->toBeFalse()
        ->and(Trigger::query()->whereNotNull('disabled_reason')->count())->toBe(0);

    $this->deleteJson("{$this->base}/workflows/{$workflow->id}")->assertNoContent();
    $this->deleteJson("{$this->base}/workflows/{$workflow->id}/force")->assertNoContent();
    expect($triggers())->toBe(0);
});

it('keeps a restored workflow\'s triggers paused when the plan has no room for them any more', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['active_triggers' => 1]]);
    $make = fn (): Workflow => publishGraph(blankWorkflow($this->workspace), [
        ['key' => 'daily', 'type' => 'schedule_trigger', 'config' => ['cron' => '0 9 * * *']],
        ['key' => 'greet', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'hi']],
    ], [['from' => 'daily', 'to' => 'greet']]);
    $first = $make();
    $this->deleteJson("{$this->base}/workflows/{$first->id}")->assertNoContent();
    $make();

    $this->postJson("{$this->base}/workflows/{$first->id}/restore")->assertOk();

    $trigger = Trigger::query()->where('target_id', $first->id)->sole();
    expect($trigger->is_active)->toBeFalse()->and($trigger->disabled_reason)->toBeNull();
});

it('swaps a trigger for another at the plan limit, and refuses two at once without changing the live ones', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['active_triggers' => 1]]);
    $workflow = blankWorkflow($this->workspace);
    $graph = fn (string ...$triggers): array => [
        [...array_map(fn (string $key): array => ['key' => $key, 'type' => 'schedule_trigger', 'config' => ['cron' => '0 9 * * *']], $triggers), ['key' => 'greet', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'hi']]],
        array_map(fn (string $key): array => ['from' => $key, 'to' => 'greet'], $triggers),
    ];

    publishGraph($workflow, ...$graph('first'));
    publishGraph($workflow, ...$graph('second'));

    expect(Trigger::query()->where('target_id', $workflow->id)->pluck('trigger_node_key')->all())->toBe(['second']);

    expect(fn (): Workflow => publishGraph($workflow, ...$graph('second', 'third')))->toThrow(PlanLimitExceeded::class);
    expect(Trigger::query()->where('target_id', $workflow->id)->pluck('trigger_node_key')->all())->toBe(['second']);
});
