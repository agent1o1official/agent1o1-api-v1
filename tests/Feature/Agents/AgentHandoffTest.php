<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskStatus;
use App\Enums\Orb\ThreadKind;
use App\Enums\Runtime\MessageRole;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Channels\ChannelAccount;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use App\Services\Orb\OrbHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDriver;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->driver = new FakeChannelDriver;
    $driver = $this->driver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): FakeChannelDriver => $driver);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Shop Helper', 'description' => 'Answers shop questions'])->json('data.agent.id'));
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->json('data.account.id'));
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
    $this->customer = fn (string $id, string $text) => $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => $id, 'from' => 'cust-1', 'chat' => 'chat-cust-1', 'name' => 'Ana', 'text' => $text]]], ['X-Fake-Signature' => 'ok'])->assertOk();
});

it('hands a customer to the owner as a task, brings their messages to it, sends the owner\'s reply, and hands back to the agent', function (): void {
    RuntimeAgent::fake([
        new ToolCall('c1', 'hand_off_to_owner', ['reason' => 'Wants a refund over the limit', 'summary' => 'Order A1, broken lamp, wants 200 back']),
        'A person will get back to you here.',
        'Glad that is sorted. Anything else?',
    ]);

    ($this->customer)('m1', 'My lamp arrived broken, I want 200 back');

    $conversation = AgentConversation::query()->sole();
    $task = Task::query()->sole();
    expect($conversation->isHandedOff())->toBeTrue()
        ->and($conversation->handoff_task_id)->toBe($task->id)
        ->and($task->origin)->toBe(TaskOrigin::Handoff)
        ->and($task->needs_input)->toBeTrue()
        ->and($task->user_id)->toBe($this->workspace->owner_id)
        ->and($task->thread?->messages()->value('content'))->toContain('Order A1, broken lamp')
        ->and(Thread::query()->where('kind', ThreadKind::Main)->sole()->messages()->sole()->kind)->toBe(MessageKind::TaskUpdate)
        ->and(array_column($this->driver->sent, 'text'))->toBe(['A person will get back to you here.']);

    ($this->customer)('m2', 'Any news?');
    expect(Turn::query()->count())->toBe(1)
        ->and($task->thread?->messages()->latest('id')->value('content'))->toBe('Ana: Any news?');

    $this->postJson("{$this->api}/orb/tasks/{$task->id}/customer-replies", ['text' => 'Refund approved, 200 is on its way.'])->assertOk();
    expect(array_column($this->driver->sent, 'text'))->toContain('Refund approved, 200 is on its way.')
        ->and($conversation->runtimeSession?->messages()->where('role', MessageRole::Assistant)->latest('id')->value('content'))->toBe('Refund approved, 200 is on its way.');

    $this->postJson("{$this->api}/orb/tasks/{$task->id}/hand-back")->assertOk()->assertJsonPath('data.task.status', 'done');
    expect($conversation->refresh()->isHandedOff())->toBeFalse()->and($task->refresh()->status)->toBe(TaskStatus::Done);
    $this->postJson("{$this->api}/orb/tasks/{$task->id}/customer-replies", ['text' => 'late'])->assertUnprocessable();

    ($this->customer)('m3', 'Thanks!');
    expect(array_column($this->driver->sent, 'text'))->toContain('Glad that is sorted. Anything else?');
});

it('lets Orb answer a handed-over customer once the owner allows it, and hand questions to published agents', function (): void {
    RuntimeAgent::fake([
        new ToolCall('c1', 'hand_off_to_owner', ['reason' => 'Asks for a person', 'summary' => 'Wants to talk to someone']),
        'Someone will reply soon.',
        new ToolCall('c2', 'reply_to_customer', ['text' => 'Hi Ana, I am here. How can I help?']),
        'The reply is waiting for your go-ahead.',
        'Sent.',
    ]);
    ($this->customer)('m1', 'Can I talk to a person?');
    $task = Task::query()->sole();

    $this->postJson("{$this->api}/orb/messages", ['text' => 'Say hi to her for me', 'topic_id' => $task->thread_id])->assertCreated();
    $approval = Approval::query()->sole();
    expect($approval->title)->toBe('Reply to Ana')->and($approval->recipients)->toBe(['Ana'])->and($this->driver->sent)->toHaveCount(1);

    $this->postJson("{$this->api}/orb/decisions/{$approval->id}/allow")->assertOk();
    expect(array_column($this->driver->sent, 'text'))->toContain('Hi Ana, I am here. How can I help?');

    Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Draft only', 'slug' => 'draft-only']);
    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'orb']);
    expect(array_map(fn (SubagentTarget $target): string => $target->name, resolve(OrbHost::class)->subagents($session)))->toBe(['shop-helper']);
});

it('still brings a customer\'s follow-up to the owner during a handoff when the deployment is past its credit limit', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'hand_off_to_owner', ['reason' => 'Wants a refund', 'summary' => 'Broken lamp']), 'A person will get back to you here.']);
    ($this->customer)('m1', 'My lamp arrived broken');
    $task = Task::query()->sole();
    AgentDeployment::query()->update(['monthly_credit_limit' => 5]);
    Turn::query()->update(['credits' => 50]);

    ($this->customer)('m2', 'Any news?');

    expect($task->thread?->messages()->where('content', 'Ana: Any news?')->count())->toBe(1)
        ->and(Turn::query()->count())->toBe(1)
        ->and(array_column($this->driver->sent, 'text'))->toBe(['A person will get back to you here.']);
});
