<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/**
 * Publish a graph and run it, getting the finished run.
 *
 * @param  list<array<string, mixed>>  $nodes
 * @param  list<array<string, mixed>>  $edges
 * @param  array<string, mixed>  $input
 */
function controlRun(object $test, array $nodes, array $edges, array $input = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Flow', 'slug' => 'flow-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("/api/v1/workspaces/{$test->workspace->id}/workflows/{$workflow->id}/runs", ['input' => $input])->assertStatus(202)->json('data.run.id'));
}

/**
 * Get a step that sets variables.
 *
 * @param  array<string, mixed>  $variables
 *
 * @return array<string, mixed>
 */
function setStep(string $key, array $variables): array
{
    return ['key' => $key, 'type' => 'set_variable', 'config' => ['variables' => $variables]];
}

/**
 * Get two branches that each make a value, joined, then a step that uses them.
 *
 * @param  array<string, mixed>  $join
 *
 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
 */
function joinedBranches(array $join, mixed $a = 'alpha', mixed $b = 'beta'): array
{
    return [[
        setStep('a', ['name' => $a, 'n' => 1]),
        setStep('b', ['name' => $b, 'n' => 2]),
        ['key' => 'merge', 'type' => 'join_paths', 'config' => $join],
    ], [['from' => 'a', 'to' => 'merge'], ['from' => 'b', 'to' => 'merge']]];
}

/** Get one step of a run. */
function controlStep(Run $run, string $key): NodeRun
{
    return $run->nodeRuns()->where('key', $key)->sole();
}

it('sends the run down the branch of the first matching case', function (string $value, string $branch, bool $matched): void {
    expect(runNode('switch', ['value' => $value, 'cases' => ['new' => 'welcome', 'active' => 'keep', 'cancelled' => 'win-back'], 'default_branch' => 'other'], $this->workspace))
        ->toMatchArray(['result' => $branch, 'matched' => $matched]);
})->with([
    'first' => ['new', 'welcome', true],
    'last' => ['cancelled', 'win-back', true],
    'ignores capitals by default' => ['ACTIVE', 'keep', true],
    'nothing matches' => ['paused', 'other', false],
    'empty value' => ['', 'other', false],
]);

it('calls the default branch "default" unless told otherwise, and takes the first of several matching cases', function (): void {
    expect(runNode('switch', ['value' => 'x', 'cases' => ['a' => 'one']], $this->workspace)['result'])->toBe('default')
        ->and(runNode('switch', ['value' => 'x', 'cases' => ['a' => 'one'], 'default_branch' => '  '], $this->workspace)['result'])->toBe('default')
        ->and(runNode('switch', ['value' => 'gold', 'cases' => ['silver' => 'paid', 'gold' => 'paid', 'free' => 'free']], $this->workspace))->toMatchArray(['result' => 'paid', 'case' => 'gold'])
        ->and(runNode('switch', ['value' => 'pro plan', 'match' => 'contains', 'cases' => ['pro' => 'first', 'plan' => 'second']], $this->workspace))->toMatchArray(['result' => 'first', 'case' => 'pro']);
});

it('compares numbers by value and respects capital letters when asked', function (): void {
    expect(runNode('switch', ['value' => '5.0', 'cases' => ['5' => 'five']], $this->workspace)['result'])->toBe('five')
        ->and(runNode('switch', ['value' => 5, 'cases' => ['05' => 'five']], $this->workspace)['result'])->toBe('five')
        ->and(runNode('switch', ['value' => 'US', 'cases' => ['us' => 'north-america'], 'ignore_case' => false], $this->workspace)['matched'])->toBeFalse();
});

it('can match by contains, starts with, ends with and one of a list', function (string $match, string $value, string $case, bool $expected): void {
    expect(runNode('switch', ['value' => $value, 'match' => $match, 'cases' => [$case => 'hit']], $this->workspace)['matched'])->toBe($expected);
})->with([
    'contains' => ['contains', 'invoice-2043-final', '2043', true],
    'does not contain' => ['contains', 'invoice-2043-final', '9999', false],
    'starts with' => ['starts_with', 'invoice-2043', 'invoice', true],
    'ends with' => ['ends_with', 'invoice-2043', '2043', true],
    'ends with, no' => ['ends_with', 'invoice-2043', 'invoice', false],
    'in list' => ['in_list', 'GB', 'US, GB, DE', true],
    'in list, no' => ['in_list', 'FR', 'US, GB, DE', false],
]);

it('refuses a switch with no cases, a case with no branch, a match it does not know and too many cases', function (): void {
    expect(fn (): array => runNode('switch', ['value' => 'x', 'cases' => []], $this->workspace))->toThrow(InvalidArgumentException::class, 'at least one case')
        ->and(fn (): array => runNode('switch', ['value' => 'x', 'cases' => ['a' => ' ']], $this->workspace))->toThrow(InvalidArgumentException::class, 'no branch')
        ->and(fn (): array => runNode('switch', ['value' => 'x', 'cases' => ['a' => 'b'], 'match' => 'fuzzy'], $this->workspace))->toThrow(InvalidArgumentException::class, 'Unsupported match')
        ->and(fn (): array => runNode('switch', ['value' => 'x', 'cases' => array_combine(range(1, 101), range(1, 101))], $this->workspace))->toThrow(InvalidArgumentException::class, 'at most 100');
});

it('runs only the branch its value picks and skips the rest', function (string $plan, array $statuses): void {
    $run = controlRun($this, [
        ['key' => 'pick', 'type' => 'switch', 'config' => ['value' => '{{ input.plan }}', 'cases' => ['free' => 'basic', 'pro' => 'premium', 'team' => 'premium'], 'default_branch' => 'other']],
        setStep('basic', ['seen' => 'basic']),
        setStep('premium', ['seen' => 'premium']),
        setStep('other', ['seen' => 'other']),
    ], [
        ['from' => 'pick', 'to' => 'basic', 'condition' => 'basic'],
        ['from' => 'pick', 'to' => 'premium', 'condition' => 'premium'],
        ['from' => 'pick', 'to' => 'other', 'condition' => 'other'],
    ], ['plan' => $plan]);

    expect($run->nodeRuns()->whereIn('key', ['basic', 'premium', 'other'])->pluck('status', 'key')->all())->toMatchArray($statuses);
})->with([
    'pro' => ['pro', ['basic' => NodeRunStatus::Skipped, 'premium' => NodeRunStatus::Completed, 'other' => NodeRunStatus::Skipped]],
    'two cases one branch' => ['team', ['premium' => NodeRunStatus::Completed]],
    'free' => ['free', ['basic' => NodeRunStatus::Completed, 'premium' => NodeRunStatus::Skipped]],
    'default' => ['mystery', ['other' => NodeRunStatus::Completed, 'basic' => NodeRunStatus::Skipped, 'premium' => NodeRunStatus::Skipped]],
]);

it('splits a list into batches, the last one shorter, and none for an empty list', function (): void {
    expect(runNode('batch', ['items' => range(1, 7), 'size' => 3], $this->workspace))->toMatchArray(['batches' => [[1, 2, 3], [4, 5, 6], [7]], 'batch_count' => 3, 'item_count' => 7, 'has_items' => true])
        ->and(runNode('batch', ['items' => ['a', 'b'], 'size' => 50], $this->workspace)['batches'])->toBe([['a', 'b']])
        ->and(runNode('batch', ['items' => [], 'size' => 10], $this->workspace))->toMatchArray(['batches' => [], 'batch_count' => 0, 'item_count' => 0, 'has_items' => false]);
});

it('keeps the items whole, including rows, and reads json text as a list', function (): void {
    expect(runNode('batch', ['items' => [['id' => 1], ['id' => 2], ['id' => 3]], 'size' => 2], $this->workspace)['batches'])->toBe([[['id' => 1], ['id' => 2]], [['id' => 3]]])
        ->and(runNode('batch', ['items' => '[1,2,3,4]', 'size' => '2'], $this->workspace)['batches'])->toBe([[1, 2], [3, 4]]);
});

it('refuses what is not a list, a size below one and a split that would make too many batches', function (): void {
    expect(fn (): array => runNode('batch', ['items' => 'not a list', 'size' => 2], $this->workspace))->toThrow(InvalidArgumentException::class, 'must be a list')
        ->and(fn (): array => runNode('batch', ['items' => [1, 2], 'size' => 0], $this->workspace))->toThrow(InvalidArgumentException::class, 'at least 1')
        ->and(fn (): array => runNode('batch', ['items' => [1, 2], 'size' => 'many'], $this->workspace))->toThrow(InvalidArgumentException::class, 'at least 1')
        ->and(fn (): array => runNode('batch', ['items' => range(1, 1001), 'size' => 1], $this->workspace))->toThrow(InvalidArgumentException::class, 'more than 1,000 batches');
});

it('hands each batch to the next step', function (): void {
    $run = controlRun($this, [
        ['key' => 'split', 'type' => 'batch', 'config' => ['items' => '{{ input.emails }}', 'size' => 2]],
        ['key' => 'count', 'type' => 'array', 'config' => ['operation' => 'length', 'items' => '{{ nodes.split.batches }}']],
    ], [['from' => 'split', 'to' => 'count']], ['emails' => ['a', 'b', 'c', 'd', 'e']]);

    expect(controlStep($run, 'count')->output['result'])->toBe(3);
});

it('hands on what each branch produced by step name, for the next step to use', function (): void {
    [$nodes, $edges] = joinedBranches(['combine' => 'by_step']);
    $nodes[] = setStep('after', ['first' => '{{ nodes.merge.results.a.name }}', 'second' => '{{ nodes.merge.results.b.name }}']);
    $edges[] = ['from' => 'merge', 'to' => 'after'];

    $run = controlRun($this, $nodes, $edges);

    expect(controlStep($run, 'merge')->output)->toMatchArray([
        'results' => ['a' => ['name' => 'alpha', 'n' => 1], 'b' => ['name' => 'beta', 'n' => 2]],
        'count' => 2,
        'arrived' => ['a', 'b'],
        'skipped' => [],
        'failed' => [],
        'omitted' => [],
    ])
        ->and(controlStep($run, 'after')->output)->toMatchArray(['first' => 'alpha', 'second' => 'beta']);
});

it('can hand the results on as a list in the order the branches are connected, or just wait when set to hand on nothing', function (): void {
    [$listNodes, $listEdges] = joinedBranches(['combine' => 'list']);
    [$plainNodes, $plainEdges] = joinedBranches(['combine' => 'none']);

    $plain = controlStep(controlRun($this, $plainNodes, $plainEdges), 'merge');

    expect(controlStep(controlRun($this, $listNodes, $listEdges), 'merge')->output['results'])->toBe([['name' => 'alpha', 'n' => 1], ['name' => 'beta', 'n' => 2]])
        ->and($plain->status)->toBe(NodeRunStatus::Completed)
        ->and($plain->output)->toBe([]);
});

it('leaves out a result too large to carry, and says which', function (): void {
    [$nodes, $edges] = joinedBranches(['combine' => 'by_step'], str_repeat('x', 600000), str_repeat('x', 600000));

    $merge = controlStep(controlRun($this, $nodes, $edges), 'merge');

    expect($merge->output['arrived'])->toBe(['a', 'b'])
        ->and(array_keys($merge->output['results']))->toBe(['a'])
        ->and($merge->output['omitted'])->toBe(['b']);
});
