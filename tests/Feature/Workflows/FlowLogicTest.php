<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Actions\Workflows\StartWorkflowRun;
use App\Contracts\Integrations\SendsToModel;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Approvals\Approval;
use App\Models\Billing\Plan;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\Secret;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Engine\RunGraph;
use App\Services\Workflows\Engine\StepFailureHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Make and publish a workflow. */
function flow(Workspace $workspace, array $nodes, array $edges = []): Workflow
{
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Flow', 'slug' => 'flow-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return $workflow->refresh();
}

/** Start a run and get it. */
function startFlow(object $test, Workflow $workflow, array $input = []): Run
{
    return Run::query()->findOrFail($test->postJson("{$test->base}/workflows/{$workflow->id}/runs", ['input' => $input])->assertStatus(202)->json('data.run.id'));
}

/** A text step. */
function say(string $key, string $text): array
{
    return ['key' => $key, 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => $text]];
}

it('branches with router, switch and filter, and merges what arrived', function (): void {
    $workflow = flow($this->workspace, [
        ['key' => 'route', 'type' => 'router', 'config' => ['conditions' => [['path' => 'input.plan', 'operator' => 'equals', 'value' => 'pro', 'result' => 'paid']]]],
        say('paid', 'paid path'),
        say('free', 'free path'),
        ['key' => 'merge', 'type' => 'join_paths', 'config' => ['combine' => 'by_step']],
        ['key' => 'pick', 'type' => 'switch', 'config' => ['value' => '{{ input.country }}', 'cases' => ['IN' => 'india', 'US' => 'usa']]],
        say('india', 'namaste'),
        ['key' => 'gate', 'type' => 'filter', 'config' => ['path' => 'input.plan', 'operator' => 'equals', 'value' => 'pro']],
        say('passed', 'through'),
    ], [
        ['from' => 'route', 'to' => 'paid', 'condition' => 'paid'],
        ['from' => 'route', 'to' => 'free', 'condition' => 'default'],
        ['from' => 'paid', 'to' => 'merge'],
        ['from' => 'free', 'to' => 'merge'],
        ['from' => 'merge', 'to' => 'pick'],
        ['from' => 'pick', 'to' => 'india', 'condition' => 'india'],
        ['from' => 'india', 'to' => 'gate'],
        ['from' => 'gate', 'to' => 'passed', 'condition' => 'passed'],
    ]);

    $run = startFlow($this, $workflow, ['plan' => 'pro', 'country' => 'in']);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['merge'])->toMatchArray(['results' => ['paid' => ['result' => 'paid path']], 'skipped' => ['free'], 'count' => 1])
        ->and($run->output['pick'])->toMatchArray(['result' => 'india', 'matched' => true])
        ->and($run->output['passed']['result'])->toBe('through');
});

it('pauses for an approval step and a wait step, then carries on', function (): void {
    $workflow = flow($this->workspace, [
        ['key' => 'ok', 'type' => 'human_approval', 'config' => ['title' => 'Send {{ input.amount }}?', 'fields' => [['key' => 'note', 'type' => 'text', 'required' => true]]]],
        ['key' => 'hold', 'type' => 'wait', 'config' => ['timeout_seconds' => 600]],
        say('done', '{{ nodes.ok.inputs.note }} {{ nodes.hold.reply }}'),
    ], [['from' => 'ok', 'to' => 'hold'], ['from' => 'hold', 'to' => 'done']]);

    $run = startFlow($this, $workflow, ['amount' => 40]);
    $approval = Approval::query()->sole();

    expect($run->status)->toBe(RunStatus::Running)
        ->and($approval->title)->toBe('Send 40?')
        ->and($approval->form['fields'][0]['key'])->toBe('note');

    $this->postJson("{$this->base}/runs/{$run->id}/approvals/{$approval->id}/decide", ['decision' => 'approve', 'inputs' => ['note' => 'fine']])->assertOk();
    $wait = $run->nodeRuns()->where('key', 'hold')->sole();

    expect($wait->status)->toBe(NodeRunStatus::AwaitingCallback)
        ->and($wait->callback_expires_at)->not->toBeNull();

    $this->postJson("/api/hooks/wait/{$wait->callback_token}", ['reply' => 'pong'])->assertOk();

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->output['done']['result'])->toBe('fine pong');
});

it('runs a sub-workflow and loops a child workflow and a single step over items', function (): void {
    $child = flow($this->workspace, [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'item']],
        ['key' => 'up', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ nodes.in.value }}']],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'loud', 'value' => '{{ nodes.up.result }}']],
    ], [['from' => 'in', 'to' => 'up'], ['from' => 'up', 'to' => 'out']]);

    $parent = flow($this->workspace, [
        ['key' => 'sub', 'type' => 'subflow', 'config' => ['workflow_id' => $child->id, 'input' => ['item' => '{{ input.first }}']]],
        ['key' => 'each', 'type' => 'loop', 'config' => ['items_path' => 'input.list', 'workflow_id' => $child->id, 'max_concurrent' => 2]],
        ['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ input.item }}!', '_loop' => ['items_path' => 'input.list']]],
    ], [['from' => 'sub', 'to' => 'each'], ['from' => 'each', 'to' => 'shout']]);

    $run = startFlow($this, $parent, ['first' => 'hey', 'list' => ['a', 'b', 'c']]);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['sub'])->toBe(['loud' => 'HEY'])
        ->and($run->output['each']['results'])->toBe([['loud' => 'A'], ['loud' => 'B'], ['loud' => 'C']])
        ->and(array_column($run->output['shout']['results'], 'item'))->toHaveCount(3)
        ->and(Run::query()->where('parent_run_id', $run->id)->count())->toBe(7)
        ->and(Workflow::query()->where('is_internal', true)->count())->toBe(1);

    $this->getJson("{$this->base}/workflows")->assertJsonCount(2, 'data');

    $broken = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Bad', 'slug' => 'bad']);
    resolve(ReplaceWorkflowGraph::class)->handle($broken, ['nodes' => [['key' => 'x', 'type' => 'wait', 'config' => ['_loop' => ['items_path' => 'input.list']]], ['key' => 'ask', 'type' => 'human_approval', 'config' => ['fields' => [['key' => '1bad']]]]], 'edges' => [['from' => 'x', 'to' => 'ask']]]);
    $this->postJson("{$this->base}/workflows/{$broken->id}/versions")->assertUnprocessable()
        ->assertJsonFragment(['message' => "Loop mode isn't supported on flow steps."])
        ->assertJsonPath('errors.issues.1.field', 'fields');
});

it('keeps each loop result with its own item when the items finish out of order', function (): void {
    $child = flow($this->workspace, [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'item']],
        ['key' => 'hold', 'type' => 'wait', 'config' => []],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'got', 'value' => '{{ nodes.in.value }}']],
    ], [['from' => 'in', 'to' => 'hold'], ['from' => 'hold', 'to' => 'out']]);

    $parent = flow($this->workspace, [
        ['key' => 'each', 'type' => 'loop', 'config' => ['items_path' => 'input.list', 'workflow_id' => $child->id, 'max_concurrent' => 3]],
    ]);

    $run = startFlow($this, $parent, ['list' => ['a', 'b', 'c']]);
    $waits = Run::query()->where('parent_run_id', $run->id)->orderBy('loop_index')->get()
        ->map(fn (Run $item) => $item->nodeRuns()->where('key', 'hold')->sole());

    expect($waits)->toHaveCount(3);

    foreach ([2, 0, 1] as $index) {
        $this->postJson("/api/hooks/wait/{$waits[$index]->callback_token}", [])->assertOk();
    }

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->output['each']['results'])->toBe([['got' => 'a'], ['got' => 'b'], ['got' => 'c']]);
});

it('keeps keys and tokens out of a failed step\'s error', function (): void {
    config(['services.example.secret' => 'platform-secret-value-123']);

    $run = startFlow($this, flow($this->workspace, [['key' => 'hold', 'type' => 'wait', 'config' => []]]));
    $step = $run->nodeRuns()->where('key', 'hold')->sole();
    $step->forceFill(['status' => NodeRunStatus::Running, 'callback_token' => null])->save();
    $graph = RunGraph::of($run);

    resolve(StepFailureHandler::class)->handle($run, $step, $graph, new RuntimeException(
        'GET https://api.example.test/items?api_key=abc123def456 failed: key sk-abcdefghijklmnop1234, Bearer abcdefghijklmnopqrstu, platform-secret-value-123'
    ));

    expect($step->refresh()->error)->toBe(
        'GET https://api.example.test/items?api_key=[redacted] failed: key [redacted], [redacted], [redacted]'
    )->and($run->refresh()->status)->toBe(RunStatus::Failed);
});

it('keeps to the plan\'s limit on workflows running at once, without counting loop items', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_concurrent_runs' => 1]]);
    $child = flow($this->workspace, [['key' => 'hold', 'type' => 'wait', 'config' => []]]);
    $parent = flow($this->workspace, [['key' => 'each', 'type' => 'loop', 'config' => ['items_path' => 'input.list', 'workflow_id' => $child->id, 'max_concurrent' => 2]]]);

    $first = startFlow($this, $parent, ['list' => ['a', 'b']]);

    expect(Run::query()->where('parent_run_id', $first->id)->count())->toBe(2);
    NodeRun::query()->where('key', 'hold')->first()?->forceFill(['status' => NodeRunStatus::Running])->save();

    $this->postJson("{$this->base}/workflows/{$child->id}/runs", ['input' => []])
        ->assertStatus(429)
        ->assertJsonPath('errors.limit', 'max_concurrent_runs');

    $this->postJson("{$this->base}/runs/{$first->id}/cancel")->assertOk();
    $this->postJson("{$this->base}/workflows/{$child->id}/runs", ['input' => []])->assertStatus(202);
});

it('offers timezones, connected accounts and only visible workflows in step settings', function (): void {
    $connector = Connector::factory()->create(['name' => 'Acme']);
    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $connector->id, 'name' => 'Acme main', 'account_label' => 'ops@acme.test', 'data' => ['api_key' => 'x']]);
    $child = flow($this->workspace, [say('hi', 'hi')]);
    flow($this->workspace, [['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ input.item }}', '_loop' => ['items_path' => 'input.list']]]]);
    $options = fn (string $type, string $field, ?string $search = null) => $this->postJson("{$this->base}/nodes/options", array_filter(['type' => $type, 'field' => $field, 'search' => $search]))->assertOk()->json('data.options');

    expect(array_column($options('schedule_trigger', 'timezone', 'Kolkata'), 'value'))->toBe(['Asia/Kolkata'])
        ->and($options('polling_trigger', 'credential_id'))->toHaveCount(1)
        ->and($options('polling_trigger', 'credential_id')[0]['label'])->toBe('Acme main')
        ->and(Workflow::query()->where('is_internal', true)->count())->toBe(1)
        ->and(array_column($options('subflow', 'workflow_id'), 'value'))->not->toContain(Workflow::query()->where('is_internal', true)->value('id'))
        ->and(array_column($options('subflow', 'workflow_id'), 'value'))->toContain($child->id);
});

it('queues a run\'s steps and moves on their own queues, away from the app\'s other work', function (): void {
    $workflow = flow($this->workspace, [say('one', 'one')]);
    Queue::fake();

    startFlow($this, $workflow);

    Queue::assertPushedOn('workflows-dispatch', DispatchNextNodesJob::class);
    expect(new ExecuteNodeJob('step')->queue)->toBe('workflows-execute');
});

it('gives a run\'s slot to others while it only waits on a person', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_concurrent_runs' => 1]]);
    $asks = flow($this->workspace, [['key' => 'ok', 'type' => 'human_approval', 'config' => []]]);
    $other = flow($this->workspace, [say('hi', 'hi')]);
    $waiting = startFlow($this, $asks);

    expect($waiting->nodeRuns()->sole()->status)->toBe(NodeRunStatus::AwaitingApproval)
        ->and(startFlow($this, $other)->status)->toBe(RunStatus::Completed);

    $waiting->nodeRuns()->sole()->forceFill(['status' => NodeRunStatus::Running])->save();
    $this->postJson("{$this->base}/workflows/{$other->id}/runs", ['input' => []])->assertStatus(429);
});

it('gives the slot up while every run inside a loop or sub-workflow only waits', function (string $type): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_concurrent_runs' => 1]]);
    $asks = flow($this->workspace, [['key' => 'ok', 'type' => 'human_approval', 'config' => []]]);
    $middle = flow($this->workspace, [['key' => 'inner', 'type' => 'subflow', 'config' => ['workflow_id' => $asks->id]]]);
    $parent = flow($this->workspace, [['key' => 'outer', 'type' => $type, 'config' => ['workflow_id' => $middle->id, ...($type === 'loop' ? ['items_path' => 'input.list', 'max_concurrent' => 2] : [])]]]);
    $other = flow($this->workspace, [say('hi', 'hi')]);

    startFlow($this, $parent, ['list' => ['a', 'b']]);
    $approvals = NodeRun::query()->where('key', 'ok')->get();

    expect($approvals)->toHaveCount($type === 'loop' ? 2 : 1)
        ->and($approvals->every(fn (NodeRun $step): bool => $step->status === NodeRunStatus::AwaitingApproval))->toBeTrue()
        ->and(startFlow($this, $other)->status)->toBe(RunStatus::Completed);

    NodeRun::query()->where('key', 'ok')->first()?->forceFill(['status' => NodeRunStatus::Running])->save();
    $this->postJson("{$this->base}/workflows/{$other->id}/runs", ['input' => []])->assertStatus(429);
})->with(['loop', 'subflow']);

it('gives the slot up for as long as a delay lasts', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_concurrent_runs' => 1]]);
    $slow = flow($this->workspace, [['key' => 'pause', 'type' => 'delay', 'config' => ['seconds' => 3600]], say('after', 'after')], [['from' => 'pause', 'to' => 'after']]);
    $other = flow($this->workspace, [say('hi', 'hi')]);
    $delayed = startFlow($this, $slow);
    $delayed->forceFill(['status' => RunStatus::Running, 'finished_at' => null])->save();
    $delayed->nodeRuns()->where('key', 'after')->delete();
    $delayed->nodeRuns()->where('key', 'pause')->update(['pending_advance' => true]);

    expect(startFlow($this, $other)->status)->toBe(RunStatus::Completed);

    $this->travel(2)->hours();
    $this->postJson("{$this->base}/workflows/{$other->id}/runs", ['input' => []])->assertStatus(429);
});

it('runs every item of a loop on the child version its parent was published with', function (): void {
    $parent = flow($this->workspace, [['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'one {{ input.item }}', '_loop' => ['items_path' => 'input.list']]]]);
    $first = startFlow($this, $parent, ['list' => ['a']]);
    $child = Workflow::query()->where('is_internal', true)->sole();
    $original = $child->current_version_id;

    resolve(ReplaceWorkflowGraph::class)->handle($parent, ['nodes' => [['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'two {{ input.item }}', '_loop' => ['items_path' => 'input.list']]]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($parent);
    expect($child->refresh()->current_version_id)->not->toBe($original);

    $retry = Run::query()->findOrFail($this->postJson("{$this->base}/runs/{$first->id}/retry")->assertStatus(202)->json('data.run.id'));
    $items = Run::query()->where('parent_run_id', $retry->id)->get();

    expect($items->pluck('workflow_version_id')->unique()->all())->toBe([$original])
        ->and(json_encode($retry->refresh()->output['shout']['results']))->toContain('ONE A')
        ->and(Run::query()->where('parent_run_id', startFlow($this, $parent->refresh(), ['list' => ['a']])->id)->value('workflow_version_id'))->toBe($child->current_version_id);
});

it('starts a Playbook once for a trigger event, however often recovery picks the event up', function (): void {
    $workflow = flow($this->workspace, [say('a', 'x')]);
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => TriggerType::Webhook, 'config' => [], 'created_by' => $this->workspace->owner_id, 'is_active' => true]);
    $event = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Webhook, 'status' => TriggerEventStatus::Running, 'payload' => []]);
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $started = resolve(StartWorkflowRun::class)->handle($workflow, [], null, 'webhook', triggerEventId: $event->id);

    $this->travel(20)->minutes();
    Queue::swap($queue);
    foreach ([1, 2] as $attempt) {
        TriggerEvent::query()->whereKey($event->id)->update(['status' => TriggerEventStatus::Running, 'updated_at' => now()->subMinutes(20)]);
        $this->artisan('triggers:retry-stuck')->assertSuccessful();
    }

    expect(Run::query()->where('workflow_id', $workflow->id)->where('trigger_type', 'webhook')->count())->toBe(1)
        ->and($event->refresh()->status)->toBe(TriggerEventStatus::Fired)
        ->and($event->run_id)->toBe($started->id);
});

it('keeps secret values out of an approval', function (): void {
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_123']);
    $workflow = flow($this->workspace, [
        ['key' => 'ok', 'type' => 'human_approval', 'config' => ['title' => 'Use {{ secrets.API_TOKEN }}?', 'instructions' => 'Key: {{ secrets.API_TOKEN }}']],
    ]);

    startFlow($this, $workflow);

    expect(Approval::query()->sole()->only(['title', 'summary']))->toBe(['title' => 'Use [redacted]?', 'summary' => 'Key: [redacted]']);
});

it('refuses to publish an AI step that uses a secret, but not a plain variable', function (): void {
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_123']);
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'REGION', 'value' => 'eu-west', 'is_secret' => false]);
    $step = fn (string $text): array => [['key' => 'sum', 'type' => 'ai_summarize', 'config' => ['text' => $text]]];

    expect(fn (): Workflow => flow($this->workspace, $step('{{ secrets.API_TOKEN }}')))->toThrow(WorkflowInvalid::class)
        ->and(fn (): Workflow => flow($this->workspace, $step('{{ vars.API_TOKEN }}')))->toThrow(WorkflowInvalid::class)
        ->and(flow($this->workspace, $step('{{ vars.REGION }}'))->current_version_id)->not->toBeNull();
});

it('stops an already published AI step once its variable becomes a secret', function (): void {
    $secret = Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_123', 'is_secret' => false]);
    $workflow = flow($this->workspace, [['key' => 'sum', 'type' => 'ai_summarize', 'config' => ['text' => '{{ secrets.API_TOKEN }}']]]);
    $secret->update(['is_secret' => true]);

    $run = startFlow($this, $workflow);

    expect(NodeRun::query()->where('run_id', $run->id)->sole()->error)->toContain(SendsToModel::REFUSAL);
});

it("keeps a secret out of the loop's error", function (): void {
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_123']);
    $child = flow($this->workspace, [say('shout', 'hi')]);
    $workflow = flow($this->workspace, [['key' => 'each', 'type' => 'loop', 'config' => ['workflow_id' => $child->id, 'items_path' => '{{ secrets.API_TOKEN }}']]]);

    $run = startFlow($this, $workflow);

    expect(NodeRun::query()->where('run_id', $run->id)->where('key', 'each')->sole()->error)->toContain('[redacted]')->not->toContain('tok_live_123');
});
