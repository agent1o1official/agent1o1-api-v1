<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Channels\SlackStepStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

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

/** Send a signed function_executed event for a Workflow Builder step, run_workflow unless named. */
function runStep(object $test, array $inputs, string $executionId = 'Fx1', string $callback = 'run_workflow'): void
{
    $body = json_encode(['type' => 'event_callback', 'event_id' => "Ev{$executionId}", 'event' => [
        'type' => 'function_executed', 'function_execution_id' => $executionId, 'bot_access_token' => 'xwfp-step',
        'function' => ['callback_id' => $callback], 'inputs' => $inputs,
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
        'slack.com/api/users.info*' => Http::response(['ok' => true, 'user' => ['profile' => ['email' => $this->workspace->owner->email]]]),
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
        'slack.com/api/users.info*' => Http::sequence()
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

it('asks the agent on the app for the member in "Asked by" and hands Slack its answer', function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true])
        ->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    Passport::actingAs($this->workspace->owner);
    $api = "/api/v1/workspaces/{$this->workspace->id}";
    $agent = $this->postJson("{$api}/agents", ['name' => 'Shop Helper', 'instructions' => 'Answer shop questions.'])->json('data.agent.id');
    $this->postJson("{$api}/agents/{$agent}/versions")->assertCreated();
    $this->postJson("{$api}/agents/{$agent}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
    Http::fake([
        'slack.com/api/users.info*' => Http::sequence()
            ->push(['ok' => true, 'user' => ['profile' => ['email' => 'nobody@example.com']]])
            ->whenEmpty(Http::response(['ok' => true, 'user' => ['profile' => ['email' => $this->workspace->owner->email]]])),
        'slack.com/api/functions.*' => Http::response(['ok' => true]),
    ]);
    RuntimeAgent::fake(['We ship in 2 days.']);

    runStep($this, ['asked_by' => 'U9', 'question' => 'How fast do you ship?'], 'Fx1', 'ask_agent');
    runStep($this, ['asked_by' => 'U1', 'agent' => 'Someone Else', 'question' => 'How fast do you ship?'], 'Fx2', 'ask_agent');
    runStep($this, ['asked_by' => 'U1', 'question' => 'How fast do you ship?'], 'Fx3', 'ask_agent');

    $steps = SlackWorkflowStep::query()->with('run')->orderBy('function_execution_id')->get();
    expect($steps->pluck('status')->all())->toBe([SlackStepStatus::Failed, SlackStepStatus::Failed, SlackStepStatus::Completed])
        ->and($steps[1]->error)->toContain('Shop Helper')
        ->and($steps[2]->outputs['answer'])->toBe('We ship in 2 days.')
        ->and($steps[2]->outputs['conversation_link'])->toContain("/agents/{$agent}/conversations/")
        ->and($steps[2]->run->status)->toBe(RunStatus::Completed)
        ->and($steps[2]->run->triggered_by)->toBe($this->workspace->owner_id);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'functions.completeSuccess') && $request['function_execution_id'] === 'Fx3' && $request['outputs']['answer'] === 'We ship in 2 days.');
});
