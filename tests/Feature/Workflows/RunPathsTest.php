<?php

declare(strict_types=1);

use App\Actions\Approvals\ResolveApproval;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Actions\Workflows\StartWorkflowRun;
use App\Actions\Workflows\TrashWorkflow;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Approvals\Approval;
use App\Models\Billing\Plan;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\DataTransform\MathNode;
use App\Services\Workflows\Diagnostics\NodeTester;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Make a workflow from a map of steps and a list of [from, to, condition], without publishing it. */
function pathDraft(object $test, array $nodes, array $edges = [], ?Workflow $workflow = null): Workflow
{
    $workflow ??= Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Paths', 'slug' => 'paths-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, [
        'nodes' => array_map(fn (string $key, array $node): array => ['key' => $key, 'type' => $node[0], 'config' => $node[1]], array_keys($nodes), $nodes),
        'edges' => array_map(fn (array $edge): array => ['from' => $edge[0], 'to' => $edge[1], 'condition' => $edge[2] ?? null], $edges),
    ]);

    return $workflow->refresh();
}

/** Make and publish one. */
function pathFlow(object $test, array $nodes, array $edges = []): Workflow
{
    $workflow = pathDraft($test, $nodes, $edges);
    resolve(PublishWorkflow::class)->handle($workflow);

    return $workflow->refresh();
}

/** Start a run and get it as it stands. */
function pathRun(object $test, Workflow $workflow, array $input = []): Run
{
    return Run::query()->findOrFail($test->postJson("{$test->base}/workflows/{$workflow->id}/runs", ['input' => $input])->assertStatus(202)->json('data.run.id'));
}

/** A step that succeeds with a text. */
function pathText(string $text = 'x', array $options = []): array
{
    return ['string', ['operation' => 'trim', 'text' => $text, ...($options === [] ? [] : ['_options' => $options])]];
}

/** A step that always fails. */
function pathBroken(array $options = []): array
{
    return ['math', ['operation' => 'divide', 'a' => '1', 'b' => '0', ...($options === [] ? [] : ['_options' => $options])]];
}

/** Get each step's status by key. */
function pathSteps(Run $run): array
{
    return $run->nodeRuns()->get()->mapWithKeys(fn (NodeRun $step): array => [$step->key => $step->status->value])->sortKeys()->all();
}

it('runs the step where the branches of a router meet again, whichever was taken', function (string $plan, array $steps): void {
    $router = ['router', ['conditions' => [['path' => 'input.plan', 'operator' => 'equals', 'value' => 'pro', 'result' => 'paid']]]];
    $workflow = pathFlow($this, ['route' => $router, 'paid' => pathText(), 'free' => pathText(), 'extra' => pathText(), 'after' => pathText('done')], [['route', 'paid', 'paid'], ['route', 'free', 'default'], ['paid', 'extra'], ['extra', 'after'], ['free', 'after']]);

    $run = pathRun($this, $workflow, ['plan' => $plan]);

    expect($run->status)->toBe(RunStatus::Completed)->and(pathSteps($run))->toBe($steps);
})->with([
    'the long way' => ['pro', ['after' => 'completed', 'extra' => 'completed', 'free' => 'skipped', 'paid' => 'completed', 'route' => 'completed']],
    'the short way' => ['basic', ['after' => 'completed', 'extra' => 'skipped', 'free' => 'completed', 'paid' => 'skipped', 'route' => 'completed']],
]);

it('runs an error handler only when its step fails, and carries on from either', function (array $step, array $steps): void {
    $workflow = pathFlow($this, ['work' => $step, 'alert' => pathText(), 'after' => pathText()], [['work', 'alert', 'error'], ['work', 'after'], ['alert', 'after']]);

    $run = pathRun($this, $workflow);

    expect($run->status)->toBe(RunStatus::Completed)->and(pathSteps($run))->toBe($steps);
})->with([
    'it worked' => [pathText(), ['after' => 'completed', 'alert' => 'skipped', 'work' => 'completed']],
    'it failed' => [pathBroken(), ['after' => 'completed', 'alert' => 'completed', 'work' => 'failed']],
]);

it('does not start an error handler while its step still waits, and takes it when an approval is rejected', function (): void {
    $workflow = pathFlow($this, ['ask' => ['human_approval', ['_options' => ['continue_on_error' => true]]], 'yes' => pathText(), 'no' => pathText()], [['ask', 'yes'], ['ask', 'no', 'error']]);
    $run = pathRun($this, $workflow);
    expect(pathSteps($run))->toBe(['ask' => 'awaiting_approval']);

    resolve(ResolveApproval::class)->handle(Approval::query()->sole(), false, $this->workspace->owner);
    expect(pathSteps($run))->toBe(['ask' => 'failed', 'no' => 'completed', 'yes' => 'skipped']);
});

it('never carries on past a rejected approval, even when the step is set to', function (): void {
    $run = pathRun($this, pathFlow($this, ['ask' => ['human_approval', ['_options' => ['continue_on_error' => true]]], 'pay' => pathText()], [['ask', 'pay']]));

    resolve(ResolveApproval::class)->handle(Approval::query()->sole(), false, $this->workspace->owner);

    expect($run->refresh()->status)->toBe(RunStatus::Failed)->and(pathSteps($run))->toBe(['ask' => 'failed']);
});

it('reaches a merge past a step set to carry on when it fails', function (): void {
    $run = pathRun($this, pathFlow($this, ['bad' => pathBroken(['continue_on_error' => true]), 'good' => pathText(), 'merge' => ['join_paths', []], 'after' => pathText()], [['bad', 'merge'], ['good', 'merge'], ['merge', 'after']]));

    expect(pathSteps($run))->toBe(['after' => 'completed', 'bad' => 'failed', 'good' => 'completed', 'merge' => 'completed'])->and($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['merge'])->toMatchArray(['results' => ['good' => ['result' => 'x']], 'failed' => ['bad']]);
});

it('keeps a merge waiting for a delay on one of its branches', function (): void {
    Queue::fake();
    $workflow = pathFlow($this, ['slow' => ['delay', ['seconds' => 600]], 'fast' => pathText(), 'merge' => ['join_paths', []]], [['slow', 'merge'], ['fast', 'merge']]);
    $run = pathRun($this, $workflow);
    app()->call([new DispatchNextNodesJob($run->id), 'handle']);
    $step = fn (string $key): NodeRun => $run->nodeRuns()->where('key', $key)->sole();
    app()->call([new ExecuteNodeJob($step('slow')->id), 'handle']);
    app()->call([new ExecuteNodeJob($step('fast')->id), 'handle']);

    app()->call([new DispatchNextNodesJob($run->id, $step('fast')->id), 'handle']);
    expect(pathSteps($run))->not->toHaveKey('merge');

    app()->call([new DispatchNextNodesJob($run->id, $step('slow')->id), 'handle']);
    expect(pathSteps($run)['merge'])->toBe('pending');
});

it('stops at a filter that does not pass, also along a plain connection', function (string $value, string $next): void {
    $workflow = pathFlow($this, ['gate' => ['filter', ['path' => 'input.x', 'operator' => 'equals', 'value' => '1']], 'next' => pathText(), 'else' => pathText()], [['gate', 'next'], ['gate', 'else', 'failed']]);

    expect(pathSteps(pathRun($this, $workflow, ['x' => $value]))['next'])->toBe($next);
})->with([['1', 'completed'], ['2', 'skipped']]);

it('retries a sub-workflow and then carries on past it when set to', function (): void {
    $child = pathFlow($this, ['bad' => pathBroken()]);
    $options = ['max_attempts' => 2, 'continue_on_error' => true];
    $run = pathRun($this, pathFlow($this, ['sub' => ['subflow', ['workflow_id' => $child->id, '_options' => $options]], 'after' => pathText()], [['sub', 'after']]));

    expect($run->status)->toBe(RunStatus::Completed)
        ->and(pathSteps($run))->toBe(['after' => 'completed', 'sub' => 'failed'])
        ->and(Run::query()->where('parent_run_id', $run->id)->count())->toBe(2);
});

it('retries only the items of a loop that failed', function (): void {
    $child = pathFlow($this, ['div' => ['math', ['operation' => 'divide', 'a' => '10', 'b' => '{{ input.item }}']]]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id, 'on_item_error' => 'collect_errors', '_options' => ['max_attempts' => 2, 'continue_on_error' => true]]], 'after' => pathText()], [['each', 'after']]), ['list' => [5, 0, 2]]);
    $step = $run->nodeRuns()->where('key', 'each')->sole();

    expect(Run::query()->where('parent_run_id', $run->id)->pluck('loop_index')->sort()->values()->all())->toBe([0, 1, 1, 2])
        ->and($step->status)->toBe(NodeRunStatus::Failed)
        ->and(array_keys($step->output['results']))->toBe([0, 2])
        ->and($step->output['errors'])->toBe([1 => "Can't divide by zero."])
        ->and(pathSteps($run)['after'])->toBe('completed');
});

it('says what is wrong with the list of a loop instead of skipping it', function (array $input, string $path, string $error): void {
    config()->set('workflows.max_loop_items', 3);
    $child = pathFlow($this, ['x' => pathText()]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => $path, 'workflow_id' => $child->id]]]), $input);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($error);
})->with([
    'a path to nothing' => [['list' => [1]], 'input.rows', 'There is no list to loop over at "input.rows". Check the path, such as nodes.fetch.rows.'],
    'too many items' => [['list' => [1, 2, 3, 4]], 'input.list', 'This list has 4 items, and a loop can take up to 3. Split it into smaller lists.'],
]);

it('loops over an empty list, and one given as a template', function (): void {
    $child = pathFlow($this, ['x' => pathText('{{ input.item }}')]);

    expect(pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id]]]), ['list' => []])->status)->toBe(RunStatus::Completed)
        ->and(pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => '{{ input.list }}', 'workflow_id' => $child->id]]]), ['list' => ['a']])->output['each']['results'][0]['x']['result'])->toBe('a');
});

it('lets a step in loop mode use the steps before it and the run input', function (): void {
    $workflow = pathFlow($this, ['before' => pathText('Hello'), 'each' => ['string', ['operation' => 'trim', 'text' => '{{ nodes.before.result }} {{ input.mood }} {{ input.item }}', '_loop' => ['items_path' => 'input.list']]]], [['before', 'each']]);

    expect(pathRun($this, $workflow, ['list' => ['ana', 'bo'], 'mood' => 'dear'])->output['each']['results'])->toBe([['item' => ['result' => 'Hello dear ana']], ['item' => ['result' => 'Hello dear bo']]]);
});

it('refuses to publish a workflow that leads back to itself', function (): void {
    $first = pathFlow($this, ['x' => pathText()]);
    $second = pathFlow($this, ['sub' => ['subflow', ['workflow_id' => $first->id]]]);

    foreach ([$first, $second] as $called) {
        pathDraft($this, ['again' => ['subflow', ['workflow_id' => $called->id]]], [], $first);
        expect(fn () => resolve(PublishWorkflow::class)->handle($first))->toThrow(WorkflowInvalid::class);
    }

    $this->postJson("{$this->base}/workflows/{$first->id}/validate")->assertOk()->assertJsonPath('data.details.0.message', 'This step would run this same workflow again, without end. Pick another workflow.');
});

it('publishes a failure connection back up the workflow, still starting at the top', function (): void {
    $workflow = pathFlow($this, ['start' => pathText(), 'work' => pathBroken()], [['start', 'work'], ['work', 'start', 'error']]);

    $run = pathRun($this, $workflow);

    expect($workflow->isPublished())->toBeTrue()
        ->and(pathSteps($run))->toMatchArray(['start' => 'completed', 'work' => 'failed']);
});

it('stops workflows that call each other, or nest too deep, while they run', function (): void {
    $loop = pathFlow($this, ['sub' => ['subflow', ['workflow_id' => '{{ input.next }}', 'input' => ['next' => '{{ input.next }}']]]]);
    $run = pathRun($this, $loop, ['next' => $loop->id]);
    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('This step would run a workflow that is already running it, without end.');

    config()->set('workflows.max_nesting', 2);
    $chain = pathFlow($this, ['x' => pathText()]);

    foreach (range(1, 3) as $level) {
        $chain = pathFlow($this, ['sub' => ['subflow', ['workflow_id' => $chain->id]]]);
    }

    expect(pathRun($this, $chain)->error)->toBe('Workflows can run inside each other up to 2 deep.');
});

it('counts what loops spend toward the limit of credits for one run', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['max_run_credits' => 3]]);
    $child = pathFlow($this, ['x' => pathText()]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id]]]), ['list' => [1, 2, 3, 4, 5, 6]]);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and(Run::query()->where('parent_run_id', $run->id)->where('status', RunStatus::Completed)->count())->toBe(3)
        ->and($run->credits_accrued)->toBeGreaterThanOrEqual(3);
});

it('runs a side branch again that was cancelled when retrying from a step', function (): void {
    $workflow = pathFlow($this, ['start' => pathText(), 'side' => ['wait', []], 'ask' => ['human_approval', []], 'merge' => ['join_paths', []], 'after' => pathText()], [['start', 'side'], ['start', 'ask'], ['side', 'merge'], ['ask', 'merge'], ['merge', 'after']]);
    $first = pathRun($this, $workflow);
    resolve(ResolveApproval::class)->handle(Approval::query()->sole(), false, $this->workspace->owner);
    expect(pathSteps($first))->toBe(['ask' => 'failed', 'side' => 'cancelled', 'start' => 'completed']);

    $retry = Run::query()->findOrFail($this->postJson("{$this->base}/runs/{$first->id}/retry", ['from_node_key' => 'ask'])->assertStatus(202)->json('data.run.id'));
    expect(pathSteps($retry))->toBe(['ask' => 'awaiting_approval', 'side' => 'awaiting_callback', 'start' => 'completed']);

    resolve(ResolveApproval::class)->handle(Approval::query()->where('status', 'pending')->sole(), true, $this->workspace->owner);
    $this->postJson('/api/hooks/wait/'.$retry->nodeRuns()->where('key', 'side')->sole()->callback_token)->assertOk();

    expect($retry->refresh()->status)->toBe(RunStatus::Completed)->and(pathSteps($retry)['after'])->toBe('completed');
});

it('moves on runs whose queued work was lost, unless that was long ago', function (string $lost, int $hours, RunStatus $status): void {
    $workflow = pathFlow($this, ['a' => pathText(), 'b' => pathText()], [['a', 'b']]);
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $run = pathRun($this, $workflow);

    if ($lost !== 'the start') {
        $run->nodeRuns()->create(['key' => 'a', 'type' => 'string', 'input' => []])->forceFill($lost === 'a step' ? [] : ['status' => NodeRunStatus::Completed, 'output' => ['result' => 'x'], 'finished_at' => now(), 'pending_advance' => $lost === 'moving on'])->save();
    }

    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();
    expect($run->refresh()->status)->toBe(RunStatus::Running);

    $this->travel(20)->minutes();
    Queue::swap($queue);
    $this->travel($hours)->hours();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();

    expect($run->refresh()->status)->toBe($status);
})->with(['the start', 'a step', 'moving on', 'what came next'])->with([[0, RunStatus::Completed], [30, RunStatus::Failed]]);

it('picks up a loop and a sub-workflow whose runs finished without telling them', function (string $type): void {
    $child = pathFlow($this, ['hold' => ['wait', []]]);
    $run = pathRun($this, pathFlow($this, ['outer' => [$type, ['workflow_id' => $child->id, 'items_path' => 'input.list', 'max_concurrent' => 2]], 'after' => pathText()], [['outer', 'after']]), ['list' => [1, 2]]);
    Run::query()->where('parent_run_id', $run->id)->update(['status' => RunStatus::Completed, 'finished_at' => now(), 'output' => json_encode(['got' => 1])]);

    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();
    expect($run->refresh()->status)->toBe(RunStatus::Running);

    $this->travel(20)->minutes();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();

    expect($run->refresh()->status)->toBe(RunStatus::Completed)->and(pathSteps($run))->toBe(['after' => 'completed', 'outer' => 'completed']);
})->with(['loop', 'subflow']);

it('leaves a retry and a delay their time before counting them as lost', function (): void {
    Queue::fake();
    $run = pathRun($this, pathFlow($this, ['a' => pathText('x', ['max_attempts' => 5, 'retry_delay_seconds' => 1800]), 'wait' => ['delay', ['seconds' => 7200]], 'b' => pathText()], [['wait', 'b']]));
    $run->nodeRuns()->create(['key' => 'a', 'type' => 'string', 'input' => [], 'attempt' => 2, 'max_attempts' => 5, 'retry_delay_seconds' => 1800]);
    $run->nodeRuns()->create(['key' => 'wait', 'type' => 'delay', 'input' => []])->forceFill(['status' => NodeRunStatus::Completed, 'output' => ['seconds' => 7200], 'finished_at' => now(), 'pending_advance' => true])->save();
    $queued = fn (): array => [Queue::pushed(ExecuteNodeJob::class)->count(), Queue::pushed(DispatchNextNodesJob::class)->count()];
    $before = $queued();

    $this->travel(40)->minutes();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();
    expect($queued())->toBe($before);

    $this->travel(3)->hours();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();
    expect($queued())->toBe([$before[0] + 1, $before[1] + 1]);
});

it('fails a step lost twice before it began, rather than queueing it for ever', function (): void {
    $workflow = pathFlow($this, ['a' => pathText()]);
    Queue::fake();
    $run = pathRun($this, $workflow);
    $step = $run->nodeRuns()->create(['key' => 'a', 'type' => 'string', 'input' => []]);

    new ExecuteNodeJob($step->id)->failed(new RuntimeException('Lost'));
    Queue::assertPushed(ExecuteNodeJob::class, fn (ExecuteNodeJob $job): bool => $job->afterLoss);
    Queue::pushed(ExecuteNodeJob::class)->last()->failed(new RuntimeException('Lost'));

    expect($run->refresh()->status)->toBe(RunStatus::Failed)->and(Queue::pushed(ExecuteNodeJob::class))->toHaveCount(1);
});

it('ends every wait past its time, also when one of them can\'t be', function (): void {
    $workflow = pathFlow($this, ['hold' => ['wait', ['timeout_seconds' => 60]]]);
    [$broken, $first, $second] = [pathRun($this, $workflow), pathRun($this, $workflow), pathRun($this, $workflow)];
    Run::query()->whereKey($broken->id)->update(['workflow_version_id' => null]);

    $this->travel(5)->minutes();
    $this->artisan('workflows:expire-waits')->assertSuccessful();

    expect($first->refresh()->status)->toBe(RunStatus::Failed)->and($second->refresh()->status)->toBe(RunStatus::Failed);
});

it('refuses a connection named after a branch its step does not have', function (string $type, array $config, string $wrong, string $right): void {
    $publish = fn (string $branch): Workflow => pathFlow($this, ['pick' => [$type, $config], 'next' => pathText()], [['pick', 'next', $branch]]);

    expect(fn (): Workflow => $publish($wrong))->toThrow(WorkflowInvalid::class)->and($publish($right)->isPublished())->toBeTrue();
})->with([
    ['router', ['conditions' => [['path' => 'input.x', 'operator' => 'is_empty', 'result' => 'none']]], 'nome', 'none'],
    ['router', ['conditions' => [['path' => 'input.x', 'operator' => 'is_empty', 'result' => 'none']]], 'other', 'default'],
    ['switch', ['value' => '{{ input.x }}', 'cases' => ['1' => 'one'], 'default_branch' => 'rest'], 'default', 'rest'],
    ['filter', ['path' => 'input.x', 'operator' => 'is_empty'], 'pass', 'passed'],
]);

it('warns when branches running side by side meet in a plain step, and not when only one can arrive', function (): void {
    $router = ['router', ['conditions' => [['path' => 'input.x', 'operator' => 'is_empty', 'result' => 'none']]]];
    $warned = fn (Workflow $workflow): array => array_values(array_filter(array_map(fn (array $finding): ?string => str_contains($finding['message'], 'side by side') ? $finding['node_key'] : null, $this->postJson("{$this->base}/workflows/{$workflow->id}/dry-run")->assertOk()->json('data.dry_run.findings'))));

    expect($warned(pathDraft($this, ['s' => pathText(), 'a' => pathText(), 'b' => pathText(), 'end' => pathText()], [['s', 'a'], ['s', 'b'], ['a', 'end'], ['b', 'end']])))->toBe(['end'])
        ->and($warned(pathDraft($this, ['s' => pathText(), 'a' => pathText(), 'b' => pathText(), 'end' => ['join_paths', []]], [['s', 'a'], ['s', 'b'], ['a', 'end'], ['b', 'end']])))->toBe([])
        ->and($warned(pathDraft($this, ['s' => $router, 'a' => pathText(), 'b' => pathText(), 'end' => pathText()], [['s', 'a', 'none'], ['s', 'b', 'default'], ['a', 'end'], ['b', 'end']])))->toBe([])
        ->and($warned(pathDraft($this, ['s' => pathText(), 'a' => pathText(), 'end' => pathText()], [['s', 'a', 'error'], ['s', 'end'], ['a', 'end']])))->toBe([]);
});

it('fails a retry over a step that fails afresh, while still allowing the failures it copied', function (): void {
    $workflow = pathFlow($this, ['start' => pathText(), 'bad' => pathBroken(['continue_on_error' => true]), 'worse' => pathBroken()], [['start', 'bad'], ['bad', 'worse']]);
    $first = pathRun($this, $workflow);
    expect($first->status)->toBe(RunStatus::Failed);

    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $retry = Run::query()->findOrFail($this->postJson("{$this->base}/runs/{$first->id}/retry", ['from_node_key' => 'worse'])->assertStatus(202)->json('data.run.id'));
    $copied = $retry->nodeRuns()->where('key', 'bad')->sole();
    $fresh = $retry->nodeRuns()->where('key', 'worse')->sole();
    expect($copied->carried_over)->toBeTrue()->and($fresh->carried_over)->toBeFalse();

    $fresh->forceFill(['status' => NodeRunStatus::Failed, 'error' => 'Boom.', 'finished_at' => now(), 'pending_advance' => true])->save();
    $this->travel(20)->minutes();
    Queue::swap($queue);
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();

    expect($retry->refresh()->status)->toBe(RunStatus::Failed);
});

it('keeps the original deadline of a copied delay when retrying a failed branch', function (): void {
    Queue::fake();
    $workflow = pathFlow($this, ['start' => pathText(), 'slow' => ['delay', ['seconds' => 3600]], 'after' => pathText(), 'bad' => pathBroken()], [['start', 'slow'], ['slow', 'after'], ['start', 'bad']]);
    $first = pathRun($this, $workflow);
    $done = ['status' => NodeRunStatus::Completed, 'output' => ['seconds' => 3600], 'started_at' => now()->subMinute(), 'finished_at' => now()->subMinute()];
    $first->nodeRuns()->create(['key' => 'start', 'type' => 'string', 'input' => [], ...$done, 'output' => ['result' => 'x']]);
    $first->nodeRuns()->create(['key' => 'slow', 'type' => 'delay', 'input' => [], ...$done, 'pending_advance' => true]);
    $first->nodeRuns()->create(['key' => 'bad', 'type' => 'math', 'input' => [], 'status' => NodeRunStatus::Failed, 'error' => 'Boom.', 'finished_at' => now()]);
    $first->forceFill(['status' => RunStatus::Failed, 'finished_at' => now()])->save();

    $retry = Run::query()->findOrFail($this->postJson("{$this->base}/runs/{$first->id}/retry", ['from_node_key' => 'bad'])->assertStatus(202)->json('data.run.id'));
    $slow = $retry->nodeRuns()->where('key', 'slow')->sole();

    Queue::assertPushed(DispatchNextNodesJob::class, fn (DispatchNextNodesJob $job): bool => $job->settledNodeRunId === $slow->id && $job->delay instanceof DateTimeInterface && CarbonImmutable::instance($job->delay)->betweenIncluded(now()->addMinutes(58), now()->addMinutes(60)));
});

it('refuses to retry one item of a loop on its own, and leaves the finished parent as it was', function (): void {
    $child = pathFlow($this, ['x' => pathText('{{ input.item }}')]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id]]]), ['list' => [1, 2]]);
    $item = Run::query()->where('parent_run_id', $run->id)->where('loop_index', 0)->firstOrFail();
    $runs = Run::query()->count();

    $this->postJson("{$this->base}/runs/{$item->id}/retry")->assertStatus(409);

    expect(Run::query()->count())->toBe($runs)->and($run->refresh()->status)->toBe(RunStatus::Completed);
});

it('joins only the branches that actually reached it', function (): void {
    $workflow = pathFlow($this, ['start' => pathText(), 'gate' => ['filter', ['path' => 'input.x', 'operator' => 'equals', 'value' => '1']], 'ok' => pathText('good'), 'merge' => ['join_paths', []]], [['start', 'gate'], ['start', 'ok'], ['gate', 'merge'], ['ok', 'merge']]);

    $run = pathRun($this, $workflow, ['x' => '2']);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['merge']['arrived'])->toBe(['ok'])
        ->and($run->output['merge']['count'])->toBe(1)
        ->and(array_keys($run->output['merge']['results']))->toBe(['ok'])
        ->and($run->output['merge']['skipped'])->toBe(['gate']);
});

it('runs a sub-workflow for the same person and without pinned data when the run is live', function (): void {
    $child = pathDraft($this, ['x' => pathText('live')]);
    $child->nodes()->sole()->forceFill(['pinned_data' => ['result' => 'pinned']])->save();
    resolve(PublishWorkflow::class)->handle($child);
    $parent = pathFlow($this, ['sub' => ['subflow', ['workflow_id' => $child->id]]]);

    $run = resolve(StartWorkflowRun::class)->handle($parent, [], $this->workspace->owner, 'webhook');
    $childRun = Run::query()->where('parent_run_id', $run->id)->sole();

    expect($run->refresh()->output['sub']['x']['result'])->toBe('live')
        ->and($childRun->trigger_type)->toBe('webhook')
        ->and($childRun->triggered_by)->toBe($this->workspace->owner_id);
});

it('never runs a version that is not the looped workflow\'s own', function (): void {
    $child = pathFlow($this, ['x' => pathText()]);
    $other = pathFlow($this, ['y' => pathText()]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id, 'workflow_version_id' => $other->current_version_id]]]), ['list' => [1]]);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->error)->toBe('The referenced sub-workflow version does not exist.')
        ->and(Run::query()->where('parent_run_id', $run->id)->exists())->toBeFalse();
});

it('fails a loop whose workflow is trashed while it runs, rather than leaving it running', function (): void {
    $child = pathFlow($this, ['hold' => ['wait', []]]);
    $run = pathRun($this, pathFlow($this, ['each' => ['loop', ['items_path' => 'input.list', 'workflow_id' => $child->id]]]), ['list' => [1, 2]]);
    $held = NodeRun::query()->where('status', NodeRunStatus::AwaitingCallback)->sole();
    resolve(TrashWorkflow::class)->handle($child);

    $this->postJson("/api/hooks/wait/{$held->callback_token}")->assertOk();

    expect($run->refresh()->status)->toBe(RunStatus::Failed)
        ->and($run->error)->toBe('The referenced sub-workflow does not exist or is not published.');
});

it('fails a step test whose request never finished, so it stops holding a run slot', function (): void {
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'trigger_type' => NodeTester::TRIGGER_TYPE])->markRunning();

    $this->travel(20)->minutes();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();

    expect($run->refresh()->status)->toBe(RunStatus::Failed);
});

it('never shows a database error to members when a step fails on one', function (): void {
    $workflow = pathFlow($this, ['sum' => ['math', ['operation' => 'add', 'a' => '1', 'b' => '2']]]);
    $this->partialMock(MathNode::class, fn (MockInterface $node): mixed => $node->shouldReceive('execute')->andThrow(new QueryException('pgsql', 'update "node_runs" set "output" = ?', ['s3cret'], new PDOException('connection lost'))));

    $run = pathRun($this, $workflow);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->error)->toBe('Something went wrong on our side. Try again in a moment.')
        ->and($run->nodeRuns()->sole()->error)->toBe($run->error);
});
