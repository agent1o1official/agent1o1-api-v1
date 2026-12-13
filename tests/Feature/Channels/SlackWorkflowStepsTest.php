<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Channels\SlackStepStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    $this->secret = str_repeat('s', 32);
    $this->account = ChannelAccount::query()->create([
        'workspace_id' => $this->workspace->id, 'kind' => 'slack', 'name' => 'Acme', 'external_id' => 'T1', 'webhook_secret' => Str::random(64),
        'credentials' => ['bot_token' => 'xoxb-1', 'signing_secret' => $this->secret], 'settings' => ['bot_user_id' => 'UBOT'],
    ]);
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Shout', 'slug' => 'shout-'.Str::random(6), 'allow_slack_runs' => true]);
    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [['key' => 'shout', 'type' => 'string', 'config' => ['operation' => 'uppercase', 'text' => '{{ input.name }}']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($this->workflow);
});

/** Send a signed function_executed event for the run_workflow step. */
function runStep(object $test, array $inputs, string $executionId = 'Fx1'): void
{
    $body = json_encode(['type' => 'event_callback', 'event_id' => "Ev{$executionId}", 'event' => [
        'type' => 'function_executed', 'function_execution_id' => $executionId, 'bot_access_token' => 'xwfp-step',
        'function' => ['callback_id' => 'run_workflow'], 'inputs' => $inputs,
    ]]);
    $at = time();

    $test->call('POST', route('hooks.channels', ['account' => $test->account->id, 'secret' => $test->account->webhook_secret]), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at,
        'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $test->secret),
    ], $body)->assertOk();
}

it('runs a workflow for the member in "Asked by" and hands Slack its output', function (): void {
    Http::fake([
        'slack.com/api/users.info' => Http::response(['ok' => true, 'user' => ['profile' => ['email' => $this->workspace->owner->email]]]),
        'slack.com/api/functions.completeSuccess' => Http::response(['ok' => true]),
    ]);

    runStep($this, ['asked_by' => 'U1', 'workflow_id' => $this->workflow->id, 'input' => '{"name":"ana"}']);
    runStep($this, ['asked_by' => 'U1', 'workflow_id' => $this->workflow->id, 'input' => '{"name":"ana"}']);

    $step = SlackWorkflowStep::query()->sole();
    expect($step->status)->toBe(SlackStepStatus::Completed)
        ->and($step->run->status)->toBe(RunStatus::Completed)
        ->and($step->run->triggered_by)->toBe($this->workspace->owner_id)
        ->and($step->outputs['output'])->toContain('ANA');
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'functions.completeSuccess') && $request['function_execution_id'] === 'Fx1' && $request->hasHeader('Authorization', 'Bearer xwfp-step'));
});

it('fails the step in Slack for a stranger, a workflow not allowed from Slack, or input that is not an object', function (): void {
    Http::fake([
        'slack.com/api/users.info' => Http::sequence()
            ->push(['ok' => true, 'user' => ['profile' => ['email' => 'nobody@example.com']]])
            ->push(['ok' => true, 'user' => ['profile' => ['email' => $this->workspace->owner->email]]])
            ->push(['ok' => true, 'user' => ['profile' => ['email' => $this->workspace->owner->email]]]),
        'slack.com/api/functions.completeError' => Http::response(['ok' => true]),
    ]);

    runStep($this, ['asked_by' => 'U9', 'workflow_id' => $this->workflow->id], 'Fx1');
    $this->workflow->update(['allow_slack_runs' => false]);
    runStep($this, ['asked_by' => 'U1', 'workflow_id' => $this->workflow->id], 'Fx2');
    $this->workflow->update(['allow_slack_runs' => true]);
    runStep($this, ['asked_by' => 'U1', 'workflow_id' => $this->workflow->id, 'input' => '[1,2]'], 'Fx3');

    expect(SlackWorkflowStep::query()->orderBy('function_execution_id')->pluck('error')->all())->sequence(
        fn ($error) => $error->toContain('must be a member'),
        fn ($error) => $error->toContain('Allow running from Slack'),
        fn ($error) => $error->toContain('JSON object'),
    )->and(SlackWorkflowStep::query()->whereNotNull('run_id')->count())->toBe(0);
    Http::assertSentCount(6);
});
