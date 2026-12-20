<?php

declare(strict_types=1);

use App\Enums\Runs\NodeRunStatus;
use App\Models\Billing\CreditTransaction;
use App\Models\Integrations\Secret;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Diagnostics\NodeTester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Checks', 'slug' => 'checks']);
    $this->url = "/api/v1/workspaces/{$this->workspace->id}/workflows/{$this->workflow->id}";
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'TOKEN', 'value' => 's3cretvalue']);
    Passport::actingAs($this->workspace->owner);
});

it('checks a graph with the publish rules, naming the step and field of each problem', function (): void {
    $graph = ['nodes' => [
        ['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ secrets.MISSING }} {{ secrets.TOKEN }}']],
        ['key' => 'ask', 'type' => 'ai_summarize', 'config' => ['text' => 'x', 'model_catalog_slug' => 'no-such-model']],
    ], 'edges' => [['from' => 'shout', 'to' => 'ask']]];

    $this->postJson("{$this->url}/validate", ['graph' => $graph])->assertOk()
        ->assertJsonPath('data.valid', false)
        ->assertJsonFragment(['node_key' => 'shout', 'field' => 'text', 'message' => 'No secret named MISSING. Add it or pick another.'])
        ->assertJsonFragment(['node_key' => 'ask', 'field' => 'model_catalog_slug', 'message' => 'There is no model named no-such-model. Pick another model.']);

    $this->postJson("{$this->url}/validate", ['graph' => ['nodes' => [
        ['key' => 'start', 'type' => 'schedule_trigger', 'config' => ['cron' => 'every day']],
        ['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']],
    ], 'edges' => [['from' => 'shout', 'to' => 'start']]]])
        ->assertJsonPath('data.details.0.message', 'A trigger must be the first step: remove the connection leading into it.');

    $this->postJson("{$this->url}/validate", ['graph' => ['nodes' => [
        ['key' => 'start', 'type' => 'schedule_trigger', 'config' => ['cron' => 'every day', 'batch_seconds' => 10, 'debounce_seconds' => 10]],
    ], 'edges' => []]])
        ->assertJsonFragment(['node_key' => 'start', 'field' => 'cron', 'message' => 'This schedule is not a valid cron expression.'])
        ->assertJsonFragment(['node_key' => 'start', 'field' => 'debounce_seconds', 'message' => 'Use either "Group events" or "Wait for quiet", not both.']);

    $this->postJson("{$this->url}/validate", ['graph' => ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']], ['key' => 'b', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']]], 'edges' => [['from' => 'a', 'to' => 'b'], ['from' => 'b', 'to' => 'a']]]])
        ->assertJsonPath('data.issues.0', 'The graph contains a cycle.');
});

it('dry-runs a graph, flagging fields an earlier step does not output and ones it cannot judge', function (): void {
    $this->putJson("{$this->url}/graph", ['nodes' => [
        ['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => 'https://example.com/feed']],
        ['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ nodes.read.feed.title }} {{ nodes.read.nope }}']],
        ['key' => 'tail', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => '{{ nodes.mystery.x }} {{ secrets.TOKEN }}']],
        ['key' => 'mystery', 'type' => 'math', 'config' => ['operation' => 'add']],
    ], 'edges' => [['from' => 'read', 'to' => 'shout'], ['from' => 'shout', 'to' => 'tail'], ['from' => 'shout', 'to' => 'mystery'], ['from' => 'mystery', 'to' => 'tail'], ['from' => 'mystery', 'to' => 'tail', 'condition' => 'error']]])->assertOk();

    $this->postJson("{$this->url}/nodes/{$this->workflow->nodes()->where('key', 'read')->sole()->id}/pin", ['data' => ['feed' => ['title' => 'Blog']], 'node_run_id' => (string) Str::uuid7()])->assertJsonValidationErrors('data');
    $this->postJson("{$this->url}/nodes/{$this->workflow->nodes()->where('key', 'read')->sole()->id}/pin", ['data' => ['feed' => ['title' => 'Blog']]])->assertOk();

    $dryRun = $this->postJson("{$this->url}/dry-run")->assertOk()->json('data.dry_run');

    expect($dryRun['ok'])->toBeFalse()
        ->and(array_column($dryRun['findings'], 'message'))->toContain('Uses {{ nodes.read.nope }}, but step "read" doesn\'t output that.', 'Connects to "tail" both always and on error, so "tail" also runs when this step succeeds.')
        ->and($dryRun['unverified'])->toHaveCount(1)
        ->and($dryRun['steps'][1]['resolved_config']['text'])->toBe('<string> ')
        ->and(array_column($dryRun['steps'], 'key'))->toBe(['read', 'shout', 'mystery', 'tail']);
});

it('tests one step for real, filling templates, typing them, scrubbing secrets and charging it', function (): void {
    $this->putJson("{$this->url}/graph", ['nodes' => [['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => 'hi {{ nodes.prev.name }} {{ secrets.TOKEN }}']]], 'edges' => []])->assertOk();
    $node = $this->workflow->nodes()->sole();

    $this->postJson("{$this->url}/nodes/{$node->id}/test", ['nodes' => ['prev' => ['name' => 'ana']]])->assertOk()
        ->assertJsonPath('data.node_run.status', 'completed')
        ->assertJsonPath('data.node_run.output.result', 'HI ANA [redacted]');

    $this->postJson("{$this->url}/nodes/{$node->id}/test", ['config' => ['operation' => 'substring', 'text' => 'abcdef', 'start' => '{{ input.from }}'], 'input' => ['from' => '2']])
        ->assertJsonPath('data.node_run.output.result', 'cdef');

    $this->postJson("{$this->url}/nodes/{$node->id}/test", ['config' => ['operation' => 'trim', 'text' => '{{ secrets.GONE }}']])
        ->assertOk()->assertJsonPath('data.node_run.status', 'failed')->assertJsonPath('data.node_run.error', 'No secret named GONE exists in this workspace.');

    $this->postJson("{$this->url}/nodes/{$node->id}/test", ['config' => ['operation' => 'trim']])->assertUnprocessable()->assertJsonPath('errors.issues.0.field', 'text');

    expect(Run::query()->where('trigger_type', NodeTester::TRIGGER_TYPE)->count())->toBe(3)
        ->and(CreditTransaction::query()->where('source_type', 'node_run')->count())->toBe(3)
        ->and(Run::query()->orderBy('id')->first()?->nodeRuns()->sole()->status)->toBe(NodeRunStatus::Completed);
});
