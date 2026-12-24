<?php

declare(strict_types=1);

use App\Actions\Approvals\ResolveApproval;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Runtime\NodeBinding;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Approvals\ApprovalRequested;
use App\Jobs\Runtime\ResumeTurnJob;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Laravel\Ai\Tools\Request;
use Tests\Fakes\FakeSendTool;
use Tests\Fakes\FakeSessionHost;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'runtime-test-model', 'display_name' => 'Test', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);

    FakeSendTool::$sent = 0;
    $this->host = new FakeSessionHost;
    resolve(SessionHosts::class)->register($this->host);
    $this->workspace = Workspace::factory()->create();
    $this->session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host']);
});

it('holds a risky call for approval, runs it once when approved, and tells the model the outcome', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'It is waiting for your approval.', 'Sent it to Sam.']);

    $turn = resolve(TurnLoop::class)->send($this->session, 'Send Sam a note');

    $call = ToolCall::query()->sole();
    expect($turn->status)->toBe(TurnStatus::AwaitingApproval)
        ->and($call->status)->toBe(ToolCallStatus::AwaitingApproval)
        ->and(FakeSendTool::$sent)->toBe(0)
        ->and($call->approval->destination)->toBe('sam@example.com')
        ->and($call->approval->approver_ids)->toBe([$this->workspace->owner_id]);

    resolve(ResolveApproval::class)->handle($call->approval, true, $this->workspace->owner, 'Go ahead');

    $next = $this->session->turns()->latest()->latest('id')->first();
    expect(FakeSendTool::$sent)->toBe(1)
        ->and($call->refresh()->status)->toBe(ToolCallStatus::Succeeded)
        ->and($call->result)->toBe('sent to sam@example.com')
        ->and($turn->refresh()->status)->toBe(TurnStatus::Completed)
        ->and($next->userMessage->role)->toBe(MessageRole::Decision)
        ->and($next->userMessage->content)->toContain('approved and done. Their note: Go ahead.')
        ->and($next->status)->toBe(TurnStatus::Completed)
        ->and($next->replyMessage->content)->toBe('Sent it to Sam.');
});

it('runs a call that was approved while the turn was still answering', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'It is waiting for your approval.', 'Sent it to Sam.']);
    Event::listen(ApprovalRequested::class, function (ApprovalRequested $event): void {
        resolve(ResolveApproval::class)->handle($event->approval, true, $this->workspace->owner);
    });

    $turn = resolve(TurnLoop::class)->send($this->session, 'Send Sam a note');

    $next = $this->session->turns()->latest()->latest('id')->first();
    expect(FakeSendTool::$sent)->toBe(1)
        ->and(ToolCall::query()->sole()->status)->toBe(ToolCallStatus::Succeeded)
        ->and($turn->refresh()->status)->toBe(TurnStatus::Completed)
        ->and($next->userMessage->content)->toContain('approved and done.')
        ->and($next->replyMessage->content)->toBe('Sent it to Sam.');
});

it('never runs a rejected call', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.', 'Okay, I will not send it.']);
    resolve(TurnLoop::class)->send($this->session, 'Send Sam a note');

    resolve(ResolveApproval::class)->handle(ToolCall::query()->sole()->approval, false, $this->workspace->owner, 'Not now');

    expect(FakeSendTool::$sent)->toBe(0)
        ->and(ToolCall::query()->sole()->status)->toBe(ToolCallStatus::Rejected)
        ->and($this->session->messages()->where('role', MessageRole::Decision)->value('content'))->toContain('rejected. Their note: Not now');
});

it('withdraws what a paused turn waits on when the member moves on', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.', 'Sure, something else.']);
    $paused = resolve(TurnLoop::class)->send($this->session, 'Send Sam a note');

    resolve(TurnLoop::class)->send($this->session, 'Actually, forget it');

    expect($paused->refresh()->status)->toBe(TurnStatus::Completed)
        ->and(ToolCall::query()->sole()->status)->toBe(ToolCallStatus::Expired)
        ->and(Approval::query()->sole()->status)->toBe(ApprovalStatus::Withdrawn)
        ->and(FakeSendTool::$sent)->toBe(0);
});

it('settles the run a paused turn was started for when the member moves on', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.', 'Sure, something else.']);
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Running, 'started_at' => now()]);
    resolve(TurnLoop::class)->send($this->session, 'Send Sam a note', $run->id);
    expect($run->refresh()->status)->toBe(RunStatus::AwaitingApproval)
        ->and(Approval::query()->sole()->run_id)->toBe($run->id);

    resolve(TurnLoop::class)->send($this->session, 'Actually, forget it');

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->output)->toBe(['reply' => 'Waiting.'])
        ->and($run->finished_at)->not->toBeNull();
});

it('runs risky calls directly for a host without a threshold, and always tells the model outside text is data', function (): void {
    $this->host->threshold = null;
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'Sent.']);

    expect(resolve(TurnLoop::class)->send($this->session, 'Send it')->status)->toBe(TurnStatus::Completed)
        ->and(FakeSendTool::$sent)->toBe(1)
        ->and(Approval::query()->count())->toBe(0);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), UntrustedContent::RULE));
});

it('offers bound integration steps as tools, keeping fixed settings out of the model’s reach', function (): void {
    $this->host->nodes = [new NodeBinding('table', ['operation' => 'limit', 'count' => 1], ['rows', 'operation', 'count']), new NodeBinding('missing_type')];
    $turn = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);

    $tool = collect(resolve(ToolRegistry::class)->forTurn($turn, $this->host))->first(fn (object $tool): bool => $tool->name() === 'table');

    expect(array_keys($tool->schema(new JsonSchemaTypeFactory)))->toBe(['rows'])
        ->and(collect(resolve(ToolRegistry::class)->forTurn($turn, $this->host))->contains(fn (object $tool): bool => $tool->name() === 'missing_type'))->toBeFalse();

    $output = (string) $tool->handle(new Request(['rows' => [['a' => 1], ['a' => 2]], 'operation' => 'dedupe', 'count' => 5]));

    expect($output)->toStartWith('<untrusted_content source="tool:table">')->and($output)->toContain('"row_count":1');
});

it('runs an approved action once, before a follow-up that arrived while its resume was still queued', function (): void {
    RuntimeAgent::fake([new ToolCallData('call_1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.', 'Sent it to Sam.', 'Noted.']);
    $paused = resolve(TurnLoop::class)->send($this->session, 'Send Sam a note');
    $queue = Queue::getFacadeRoot();
    Queue::fake();

    resolve(ResolveApproval::class)->handle(ToolCall::query()->sole()->approval, true, $this->workspace->owner);
    $followUp = resolve(TurnLoop::class)->send($this->session, 'Also remind me tomorrow');

    expect($paused->refresh()->status)->toBe(TurnStatus::AwaitingApproval)
        ->and($followUp->status)->toBe(TurnStatus::Waiting)
        ->and(FakeSendTool::$sent)->toBe(0);

    Queue::swap($queue);
    app()->call([new ResumeTurnJob($paused->id), 'handle']);

    expect(FakeSendTool::$sent)->toBe(1)
        ->and($paused->refresh()->status)->toBe(TurnStatus::Completed)
        ->and($followUp->refresh()->status)->toBe(TurnStatus::Completed);
});
