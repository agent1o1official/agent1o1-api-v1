<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Triggers', 'slug' => 'triggers-'.Str::random(6)]);
    Passport::actingAs($this->workspace->owner);
});

/**
 * Save a graph as the workflow's draft.
 *
 * @param  list<array<string, mixed>>  $nodes
 * @param  list<array<string, mixed>>  $edges
 */
function draftTriggers(Workflow $workflow, array $nodes, array $edges = []): void
{
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
}

/**
 * Publish two triggers feeding one shared step, each with a step of its own.
 *
 * @param  array<string, mixed>  $webhook
 */
function publishTwoTriggers(Workflow $workflow, array $webhook = [], string $cron = '0 9 * * *'): void
{
    $step = fn (string $key): array => ['key' => $key, 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => $key]];

    draftTriggers($workflow, [
        ['key' => 'hook', 'type' => 'webhook_trigger', 'config' => $webhook],
        ['key' => 'clock', 'type' => 'schedule_trigger', 'config' => ['cron' => $cron, 'timezone' => 'Asia/Kolkata']],
        $step('hook_only'),
        $step('clock_only'),
        $step('shared'),
    ], [
        ['from' => 'hook', 'to' => 'hook_only'],
        ['from' => 'clock', 'to' => 'clock_only'],
        ['from' => 'hook', 'to' => 'shared'],
        ['from' => 'clock', 'to' => 'shared'],
    ]);
    resolve(PublishWorkflow::class)->handle($workflow, publisher: $workflow->workspace->owner);
}

/**
 * Get the workflow's triggers by the step they came from.
 *
 * @return Collection<array-key, Trigger>
 */
function stepTriggers(Workflow $workflow): Collection
{
    return Trigger::query()->where('target_id', $workflow->id)->get()->keyBy('trigger_node_key');
}

/** Make a trigger through the API for the workflow. */
function apiTrigger(object $test, Workflow $workflow): string
{
    return (string) $test->postJson("{$test->base}/triggers", ['target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => 'webhook'])->assertCreated()->json('data.trigger.id');
}

it('has the four trigger steps under Triggers & Events', function (): void {
    $types = collect(resolve(NodeRegistry::class)->descriptors())->where('category', 'triggers-events')->pluck('type')->sort()->values()->all();

    expect($types)->toBe(['manual_trigger', 'polling_trigger', 'schedule_trigger', 'webhook_trigger']);
});

it('keeps the schedule and the publisher on its trigger, and leaves live triggers alone on a draft save', function (): void {
    publishTwoTriggers($this->workflow);
    $clock = stepTriggers($this->workflow)['clock'];

    expect($clock->config)->toMatchArray(['cron' => '0 9 * * *', 'timezone' => 'Asia/Kolkata'])
        ->and($clock->token)->toBeNull()
        ->and($clock->created_by)->toBe($this->workspace->owner_id);

    draftTriggers($this->workflow, [['key' => 'other', 'type' => 'webhook_trigger', 'config' => []]]);

    expect(stepTriggers($this->workflow)->keys()->sort()->values()->all())->toBe(['clock', 'hook']);
});

it('updates the schedule on republish', function (): void {
    publishTwoTriggers($this->workflow);
    publishTwoTriggers($this->workflow->refresh(), cron: '30 18 * * 1-5');

    expect(stepTriggers($this->workflow)['clock']->config['cron'])->toBe('30 18 * * 1-5');
});

it('leaves triggers made through the api alone on publish', function (): void {
    $standalone = apiTrigger($this, $this->workflow);

    publishTwoTriggers($this->workflow);

    expect(Trigger::query()->find($standalone))->not->toBeNull();
});

it("carries the webhook step's authentication to its trigger, never a provider preset", function (): void {
    publishTwoTriggers($this->workflow, ['authentication' => 'header_token', 'header_name' => 'X-Acme-Token']);
    $hook = stepTriggers($this->workflow)['hook'];

    expect($hook->config)->toMatchArray(['authentication' => 'header_token', 'header_name' => 'X-Acme-Token'])
        ->and($hook->preset_key)->toBeNull();
});

it("refuses to publish a polling step on another member's personal account", function (): void {
    $credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::factory()->create()->id,
        'name' => 'Theirs',
        'scope' => ConnectorCredentialScope::Personal,
        'created_by' => User::factory()->create()->id,
        'data' => ['api_key' => 'k'],
    ]);
    draftTriggers($this->workflow, [['key' => 'poll', 'type' => 'polling_trigger', 'config' => ['url' => 'https://feed.example.com/items', 'credential_id' => $credential->id]]]);

    expect(fn (): mixed => resolve(PublishWorkflow::class)->handle($this->workflow))->toThrow(WorkflowInvalid::class)
        ->and(stepTriggers($this->workflow))->toHaveCount(0)
        ->and($this->workflow->refresh()->current_version_id)->toBeNull();
});

it('refuses to publish a schedule or condition it could never use', function (array $step): void {
    draftTriggers($this->workflow, [$step]);

    expect(fn (): mixed => resolve(PublishWorkflow::class)->handle($this->workflow))->toThrow(WorkflowInvalid::class);
})->with([
    'bad cron' => [['key' => 'clock', 'type' => 'schedule_trigger', 'config' => ['cron' => 'every day']]],
    'bad timezone' => [['key' => 'clock', 'type' => 'schedule_trigger', 'config' => ['cron' => '0 9 * * *', 'timezone' => 'Mars/Olympus']]],
    'unknown operator' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['filters' => [['path' => 'action', 'operator' => 'sounds_like', 'value' => 'x']]]]],
    'no path' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['filters' => [['operator' => 'equals', 'value' => 'x']]]]],
    'broken pattern' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['filters' => [['path' => 'action', 'operator' => 'matches_regex', 'value' => '(']]]]],
    'unknown source' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['filters' => [['path' => 'action', 'source' => 'cookie', 'value' => 'x']]]]],
]);

it("runs only the firing trigger's branch, plus the steps it shares", function (): void {
    publishTwoTriggers($this->workflow);

    $this->postJson('/api/hooks/'.stepTriggers($this->workflow)['hook']->token, ['action' => 'opened'])->assertSuccessful();

    $run = Run::query()->where('workflow_id', $this->workflow->id)->sole();
    $statuses = $run->nodeRuns()->pluck('status', 'key');

    expect($statuses->all())->toMatchArray([
        'hook' => NodeRunStatus::Completed,
        'hook_only' => NodeRunStatus::Completed,
        'shared' => NodeRunStatus::Completed,
        'clock' => NodeRunStatus::Skipped,
        'clock_only' => NodeRunStatus::Skipped,
    ])
        ->and($run->nodeRuns()->where('key', 'hook')->sole()->output['payload'])->toBe(['action' => 'opened']);
});

it("refuses to change a step trigger's settings or delete it through the api, but lets it be paused", function (): void {
    publishTwoTriggers($this->workflow);
    $trigger = stepTriggers($this->workflow)['hook'];

    $this->patchJson("{$this->base}/triggers/{$trigger->id}", ['config' => ['filters' => []]])->assertUnprocessable();
    $this->deleteJson("{$this->base}/triggers/{$trigger->id}")->assertUnprocessable();
    $this->patchJson("{$this->base}/triggers/{$trigger->id}", ['is_active' => false])
        ->assertSuccessful()
        ->assertJsonPath('data.trigger.is_active', false)
        ->assertJsonPath('data.trigger.trigger_node_key', 'hook');
});

it('filters the trigger list by target', function (): void {
    $other = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Other', 'slug' => 'other']);
    apiTrigger($this, $this->workflow);
    apiTrigger($this, $other);

    $listed = $this->getJson("{$this->base}/triggers?target_type=workflow&target_id={$this->workflow->id}")->assertSuccessful()->json('data');

    expect($listed)->toHaveCount(1)
        ->and($listed[0]['target_id'])->toBe($this->workflow->id);
});
