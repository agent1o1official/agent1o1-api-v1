<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/**
 * Publish a graph and run it with the input, getting the finished run.
 *
 * @param  list<array<string, mixed>>  $nodes
 * @param  list<array<string, mixed>>  $edges
 * @param  array<string, mixed>  $input
 */
function ioRun(object $test, array $nodes, array $edges = [], array $input = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'IO', 'slug' => 'io-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("/api/v1/workspaces/{$test->workspace->id}/workflows/{$workflow->id}/runs", ['input' => $input])->assertStatus(202)->json('data.run.id'));
}

/**
 * Get an Input step.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function ioInput(string $key, array $config): array
{
    return ['key' => $key, 'type' => 'workflow_input', 'config' => $config];
}

/**
 * Get an Output step.
 *
 * @return array<string, mixed>
 */
function ioOutput(string $key, string $name, string $value): array
{
    return ['key' => $key, 'type' => 'workflow_output', 'config' => ['name' => $name, 'value' => $value]];
}

it('fills an input from its default and lets a step read an input it is not connected to', function (): void {
    $run = ioRun($this, [
        ioInput('topic', ['name' => 'topic']),
        ioInput('tone', ['name' => 'tone', 'default' => 'calm']),
        ['key' => 'write', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'A {{ nodes.tone.value }} note about {{ nodes.topic.value }}']],
        ioOutput('result', 'note', '{{ nodes.write.result }}'),
    ], [['from' => 'tone', 'to' => 'write'], ['from' => 'write', 'to' => 'result']], ['topic' => 'focus']);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->nodeRuns()->where('key', 'tone')->sole()->output)->toBe(['value' => 'calm'])
        ->and($run->output)->toBe(['note' => 'A calm note about focus']);
});

it('converts an input to its declared type', function (): void {
    $run = ioRun($this, [
        ioInput('count', ['name' => 'count', 'input_type' => 'number']),
        ioInput('urgent', ['name' => 'urgent', 'input_type' => 'boolean', 'default' => 'true']),
        ioInput('meta', ['name' => 'meta', 'input_type' => 'json']),
    ], [], ['count' => '3', 'meta' => '{"a":1}']);

    expect($run->nodeRuns()->where('key', 'count')->sole()->output)->toBe(['value' => 3])
        ->and($run->nodeRuns()->where('key', 'urgent')->sole()->output)->toBe(['value' => true])
        ->and($run->nodeRuns()->where('key', 'meta')->sole()->output)->toBe(['value' => ['a' => 1]]);
});

it('fails the input step when a required value is missing', function (): void {
    $run = ioRun($this, [ioInput('topic', ['name' => 'topic', 'required' => true])]);
    $step = $run->nodeRuns()->where('key', 'topic')->sole();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($step->status)->toBe(NodeRunStatus::Failed)
        ->and($step->error)->toContain('missing the required input "topic"');
});

it('leaves out an output step whose branch did not run', function (): void {
    $run = ioRun($this, [
        ioInput('status', ['name' => 'status']),
        ['key' => 'route', 'type' => 'router', 'config' => ['conditions' => [['path' => 'nodes.status.value', 'operator' => 'equals', 'value' => 'open', 'result' => 'is_open']]]],
        ioOutput('open_out', 'answer', 'opened'),
        ioOutput('closed_out', 'answer', 'closed'),
    ], [
        ['from' => 'status', 'to' => 'route'],
        ['from' => 'route', 'to' => 'open_out', 'condition' => 'is_open'],
        ['from' => 'route', 'to' => 'closed_out', 'condition' => 'default'],
    ], ['status' => 'closed']);

    expect($run->output)->toBe(['answer' => 'closed']);
});

it('refuses to publish a choice input with no choices', function (): void {
    expect(fn (): Run => ioRun($this, [ioInput('d', ['name' => 'size', 'input_type' => 'select'])]))->toThrow(WorkflowInvalid::class);
});

it('describes the output of input and output steps for later steps to pick from', function (): void {
    $registry = resolve(NodeRegistry::class);

    expect($registry->descriptor('workflow_input')?->category)->toBe('inputs-outputs')
        ->and(array_keys($registry->descriptor('workflow_input')->outputSchema['properties'] ?? []))->toBe(['value'])
        ->and(array_keys($registry->descriptor('workflow_output')->outputSchema['properties'] ?? []))->toBe(['value'])
        ->and($registry->descriptor('call_api')?->outputSchema)->toBeNull();
});
