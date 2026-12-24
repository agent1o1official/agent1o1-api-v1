<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\SubagentTaskStatus;
use App\Enums\Runtime\TurnStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Session;
use App\Models\Runtime\SubagentTask;
use App\Models\Runtime\ToolCall;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\SubAgents\SubagentTasks;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeSessionHost;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    config()->set('runtime.subagents.poll_milliseconds', 1);
    config()->set('runtime.subagents.wait_seconds', 0);
    $model = ModelCatalog::query()->create(['slug' => 'runtime-test-model', 'display_name' => 'Test', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);

    $this->host = new FakeSessionHost;
    $this->host->subagents = [new SubagentTarget('Researcher', 'Looks things up.', 'fake_host', '0199f000-0000-7000-8000-000000000001')];
    resolve(SessionHosts::class)->register($this->host);
    $this->workspace = Workspace::factory()->create();
    $this->session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host']);
});

it('hands a task to a sub-agent in its own session and collects its answer', function (): void {
    RuntimeAgent::fake([
        new ToolCallData('call_1', 'invoke_subagent', ['agent' => 'researcher', 'task' => 'Find the capital of France']),
        'Paris.',
        new ToolCallData('call_2', 'wait_for_subagents', []),
        'The researcher says Paris.',
    ]);

    $turn = resolve(TurnLoop::class)->send($this->session, 'What is the capital of France? Delegate it.');

    $task = SubagentTask::query()->sole();
    expect($turn->status)->toBe(TurnStatus::Completed)
        ->and($task->status)->toBe(SubagentTaskStatus::Completed)
        ->and($task->result)->toBe('Paris.')
        ->and($task->collected_at)->not->toBeNull()
        ->and($task->session->parent_session_id)->toBe($this->session->id)
        ->and($task->session->host_id)->toBe('0199f000-0000-7000-8000-000000000001')
        ->and(ToolCall::query()->where('tool', 'wait_for_subagents')->value('result'))->toContain('Paris.')
        ->and($turn->replyMessage->content)->toBe('The researcher says Paris.');
});

it('reports a sub-agent still waiting on approval, and refuses past the running limit or an unknown name', function (): void {
    config()->set('runtime.subagents.max_running', 1);
    RuntimeAgent::fake([
        new ToolCallData('call_1', 'invoke_subagent', ['agent' => 'Researcher', 'task' => 'Send Sam a note']),
        new ToolCallData('child_1', 'send_note', ['to' => 'sam@example.com']),
        'Waiting for approval.',
        new ToolCallData('call_2', 'invoke_subagent', ['agent' => 'Researcher', 'task' => 'Another']),
        new ToolCallData('call_3', 'invoke_subagent', ['agent' => 'Nobody', 'task' => 'x']),
        new ToolCallData('call_4', 'wait_for_subagents', []),
        'Still waiting.',
    ]);

    resolve(TurnLoop::class)->send($this->session, 'Delegate sending Sam a note');

    expect(SubagentTask::query()->sole()->status)->toBe(SubagentTaskStatus::AwaitingApproval)
        ->and(ToolCall::query()->where('tool_call_id', 'call_2')->value('result'))->toContain('Subagent limit reached')
        ->and(ToolCall::query()->where('tool_call_id', 'call_3')->value('result'))->toContain('No subagent named "Nobody"')
        ->and(ToolCall::query()->where('tool_call_id', 'call_4')->value('result'))->toContain('waiting for the person to approve');
});

it('gives the sub-agent tools only to top-level sessions whose host names sub-agents', function (): void {
    $names = function (Session $session): array {
        $turn = $session->turns()->create(['user_message_id' => $session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);

        return array_map(fn (object $tool): string => $tool->name(), resolve(ToolRegistry::class)->forTurn($turn, $this->host));
    };
    $child = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host', 'parent_session_id' => $this->session->id]);

    expect($names($this->session))->toContain('invoke_subagent', 'wait_for_subagents')
        ->and($names($child))->not->toContain('invoke_subagent');
});

it('keeps a long sub-agent going while its turn still works, and fails one that went quiet', function (): void {
    $tasks = resolve(SubagentTasks::class);
    $working = fn (string $status): SubagentTask => tap(SubagentTask::query()->create([
        'workspace_id' => $this->workspace->id,
        'parent_session_id' => $this->session->id,
        'session_id' => tap(Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host', 'host_id' => (string) Str::uuid(), 'parent_session_id' => $this->session->id]), function (Session $child) use ($status): void {
            $message = $child->messages()->create(['role' => MessageRole::User, 'content' => 'Research it']);
            $child->turns()->create(['user_message_id' => $message->id, 'status' => $status]);
        })->id,
        'target' => 'Researcher',
        'task' => 'Research it',
        'status' => SubagentTaskStatus::Running,
    ]), fn (SubagentTask $task): int => SubagentTask::query()->whereKey($task->id)->update(['updated_at' => now()->subHour()]));

    $long = $working(TurnStatus::Running->value);
    $quiet = $working(TurnStatus::Completed->value);

    $tasks->uncollected($this->session);

    expect($long->refresh()->status)->toBe(SubagentTaskStatus::Running)
        ->and($quiet->refresh()->status)->toBe(SubagentTaskStatus::Failed);
});

it('shows the sub-agents a chat has working for it and what each is doing', function (): void {
    RuntimeAgent::fake([
        new ToolCallData('call_1', 'invoke_subagent', ['agent' => 'researcher', 'task' => 'Find the capital of France']),
        'Paris.',
        'I asked the researcher.',
    ]);
    resolve(TurnLoop::class)->send($this->session, 'Delegate it.');
    Passport::actingAs($this->workspace->owner);
    $url = "/api/v1/workspaces/{$this->workspace->id}/runtime/sessions/{$this->session->id}/subagent-tasks";

    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.tasks')
        ->assertJsonPath('data.tasks.0.target', 'Researcher')
        ->assertJsonPath('data.tasks.0.status', 'completed')
        ->assertJsonPath('data.tasks.0.result', 'Paris.')
        ->assertJsonPath('data.tasks.0.current_tool', null);

    $task = SubagentTask::query()->sole();
    $task->update(['status' => SubagentTaskStatus::Running]);
    $task->session->turns()->firstOrFail()->toolCalls()->create(['session_id' => $task->session_id, 'tool_call_id' => 'x', 'tool' => 'web_search', 'arguments' => [], 'status' => 'running']);

    $this->getJson($url)->assertJsonPath('data.tasks.0.current_tool', 'web_search');
});

it('stops the sub-agents when the person stops the turn that holds the session', function (): void {
    $turnIn = fn (Session $session, TurnStatus $status) => $session->turns()->create(['user_message_id' => $session->messages()->create(['role' => MessageRole::User, 'content' => 'Go'])->id, 'status' => $status]);
    $child = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host', 'parent_session_id' => $this->session->id]);
    $task = SubagentTask::query()->create(['workspace_id' => $this->workspace->id, 'parent_session_id' => $this->session->id, 'session_id' => $child->id, 'target' => 'Researcher', 'task' => 'Go', 'status' => SubagentTaskStatus::Running]);
    $parentTurn = $turnIn($this->session, TurnStatus::Running);
    $childTurn = $turnIn($child, TurnStatus::Queued);

    resolve(TurnLoop::class)->cancel($parentTurn);

    expect($childTurn->refresh()->status)->toBe(TurnStatus::Cancelled)
        ->and($task->refresh()->status)->toBe(SubagentTaskStatus::Failed);
});

it('tells the parent when a sub-agent ran out of steps, and links to the sub-agent\'s own session', function (): void {
    config()->set('runtime.max_steps', 2);
    RuntimeAgent::fake([
        new ToolCallData('call_1', 'invoke_subagent', ['agent' => 'researcher', 'task' => 'Echo hi, then sum it up']),
        new ToolCallData('call_2', 'echo', ['text' => 'hi']),
        new ToolCallData('call_3', 'echo', ['text' => 'hi again']),
        'I asked the researcher.',
    ]);
    resolve(TurnLoop::class)->send($this->session, 'Delegate it.');

    $task = SubagentTask::query()->sole();
    expect($task->status)->toBe(SubagentTaskStatus::Completed)
        ->and($task->result)->toContain('reached its step limit');

    Passport::actingAs($this->workspace->owner);
    $runtime = "/api/v1/workspaces/{$this->workspace->id}/runtime/sessions";
    $sessionId = $this->getJson("{$runtime}/{$this->session->id}/subagent-tasks")->assertOk()->json('data.tasks.0.session_id');
    $this->getJson("{$runtime}/{$sessionId}")->assertOk()->assertJsonPath('data.session.messages.0.content', 'Echo hi, then sum it up');
});
