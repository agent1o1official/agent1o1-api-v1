<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Events\Approvals\ApprovalResolved;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentPlaceChoice;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Runtime\Message;
use App\Models\Runtime\Turn;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    config()->set('app.frontend_url', 'https://app.example.test');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->email = 'customer@example.com';
    Http::fake([
        'slack.com/api/auth.test' => Http::response(['ok' => true, 'team_id' => 'T1', 'team' => 'Acme', 'user_id' => 'UBOT']),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '1700.1']),
        'slack.com/api/users.info*' => fn () => Http::response(['ok' => true, 'user' => ['profile' => ['email' => $this->email]]]),
        'slack.com/api/canvases.create' => fn () => Http::response($this->canvases ?? ['ok' => false, 'error' => 'team_tier_cannot_create_channel_canvases']),
        'slack.com/api/chat.startStream' => fn () => Http::response($this->stream ?? ['ok' => true]),
        'slack.com/api/files.info*' => Http::response(['ok' => true, 'file' => ['permalink' => 'https://acme.slack.com/docs/F1']]),
        'slack.com/api/*' => Http::response(['ok' => true]),
    ]);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->secret = str_repeat('s', 32);
    $this->account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'slack', 'credentials' => ['bot_token' => 'xoxb-123', 'signing_secret' => $this->secret]])->assertCreated()->json('data.account.id'));
    $this->agents = array_map(function (string $name): Agent {
        $id = $this->postJson("{$this->api}/agents", ['name' => $name, 'instructions' => "You are {$name}."])->json('data.agent.id');
        $this->postJson("{$this->api}/agents/{$id}/versions")->assertCreated();

        return Agent::query()->findOrFail($id);
    }, ['Support', 'Sales bot']);
    $this->postJson("{$this->api}/agents/{$this->agents[0]->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
});

/** Send a signed Slack event. */
function slackEvent(object $test, array $event): void
{
    static $number = 0;
    $body = (string) json_encode(['type' => 'event_callback', 'event_id' => 'Ev'.$number++, 'event' => ['user' => 'U1', ...$event]]);
    $at = time();
    $test->call('POST', route('hooks.channels', ['account' => $test->account->id, 'secret' => $test->account->webhook_secret]), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $test->secret)], $body)->assertOk();
}

/** Get what was sent to a Slack method. */
function slackCalls(string $method): array
{
    return Http::recorded(fn (HttpRequest $request): bool => str_ends_with($request->url(), "/api/{$method}"))->map(fn (array $pair): array => $pair[0]->data())->values()->all();
}

it('shows a long reply while it is written, then puts the finished one in its place', function (): void {
    RuntimeAgent::fake([str_repeat('All about shipping. ', 60), 'Short.']);
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> shipping?']);

    expect(slackCalls('chat.postMessage'))->toHaveCount(1)
        ->and(slackCalls('chat.postMessage')[0]['text'])->toEndWith(' …')
        ->and(slackCalls('chat.update')[0])->toMatchArray(['channel' => 'C1', 'ts' => '1700.1', 'text' => trim(str_repeat('All about shipping. ', 60))])
        ->and(ChannelMessage::query()->where('direction', 'out')->sole()->external_message_id)->toBe('1700.1');

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C2', 'ts' => '2.0', 'text' => '<@UBOT> ok?']);
    expect(slackCalls('chat.postMessage')[1]['text'])->toBe('Short.')->and(slackCalls('chat.update'))->toHaveCount(1);
});

it('streams a long reply in a thread with Slack\'s own streaming, and edits a message where it can\'t stream', function (): void {
    $this->stream = ['ok' => true, 'ts' => '1800.1'];
    $answer = trim(str_repeat('All about shipping. ', 60));
    RuntimeAgent::fake([$answer, $answer]);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'team' => 'T1', 'text' => '<@UBOT> shipping?']);

    $started = slackCalls('chat.startStream')[0];
    $ended = slackCalls('chat.stopStream')[0];
    expect($started)->toMatchArray(['channel' => 'C1', 'thread_ts' => '1.0', 'recipient_user_id' => 'U1', 'recipient_team_id' => 'T1'])
        ->and($ended)->toMatchArray(['channel' => 'C1', 'ts' => '1800.1'])
        ->and($started['markdown_text'].($ended['markdown_text'] ?? ''))->toBe($answer)
        ->and(slackCalls('chat.postMessage'))->toBe([])->and(slackCalls('chat.update'))->toBe([])
        ->and(ChannelMessage::query()->where('direction', 'out')->sole()->external_message_id)->toBe('1800.1');

    config()->set('channels.slack.native_streaming', false);
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C2', 'ts' => '2.0', 'team' => 'T1', 'text' => '<@UBOT> again?']);

    expect(slackCalls('chat.startStream'))->toHaveCount(1)
        ->and(slackCalls('chat.postMessage')[0]['text'])->toEndWith(' …')
        ->and(slackCalls('chat.update')[0]['text'])->toBe($answer);
});

it('lets a member who manages agents pick who answers in a channel, and takes the words from anyone else as a message', function (): void {
    RuntimeAgent::fake(['From support.', 'From sales.', 'From support again.', 'Elsewhere.']);
    $say = fn (string $channel, string $ts, string $text) => slackEvent($this, ['type' => 'app_mention', 'channel' => $channel, 'ts' => $ts, 'text' => "<@UBOT> {$text}"]);

    $say('C1', '1.0', 'use Sales bot');
    expect(AgentPlaceChoice::query()->count())->toBe(0)->and(slackCalls('chat.postMessage')[0]['text'])->toBe('From support.');

    $this->email = $this->workspace->owner->email;
    $say('C1', '2.0', 'use sales bot');
    expect(slackCalls('chat.postMessage')[1]['text'])->toBe('Sales bot answers here from now on.');

    $say('C1', '3.0', 'hello');
    expect(AgentConversation::query()->latest('id')->first()->agent_id)->toBe($this->agents[1]->id);
    $say('C1', '4.0', 'agents');
    expect(slackCalls('chat.postMessage')[3]['text'])->toContain('- Sales bot (answering now)')->toContain('- Support');

    $say('C1', '5.0', 'clear');
    $say('C1', '6.0', 'hello again');
    $say('C2', '7.0', 'hello there');
    expect(AgentConversation::query()->latest('id')->first()->agent_id)->toBe($this->agents[0]->id)
        ->and(AgentConversation::query()->where('agent_id', $this->agents[1]->id)->count())->toBe(1);
});

it('hands one message to the agent a member asks for, without switching who answers', function (): void {
    RuntimeAgent::fake(['From support.', 'Sales here: 20% off.', 'Support again.']);
    $say = fn (string $ts, string $text) => slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => $ts, 'text' => "<@UBOT> {$text}"]);

    $say('1.0', 'ask Sales bot: any discounts?');
    expect(AgentConversation::query()->sole()->agent_id)->toBe($this->agents[0]->id);

    $this->email = $this->workspace->owner->email;
    $say('2.0', 'ask sales bot: any discounts?');
    $asked = AgentConversation::query()->where('agent_id', $this->agents[1]->id)->sole();
    expect(Message::query()->where('session_id', $asked->runtime_session_id)->where('role', 'user')->value('content'))->toBe('any discounts?');

    $say('3.0', 'thanks');
    expect(AgentPlaceChoice::query()->count())->toBe(0)
        ->and(slackCalls('chat.postMessage')[2]['text'])->toBe('Support again.');
});

it('puts a long answer in a canvas, or posts it whole when Slack won\'t', function (): void {
    config()->set('channels.slack.canvas_min_chars', 200);
    $answer = "# Plan\n\n".str_repeat('Do this. ', 40);
    RuntimeAgent::fake([$answer, $answer]);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> plan']);
    expect(slackCalls('chat.postMessage')[0]['text'])->toBe("*Plan*\n\n".trim(str_repeat('Do this. ', 40)));

    $this->canvases = ['ok' => true, 'canvas_id' => 'F1'];
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '2.0', 'text' => '<@UBOT> plan']);
    expect(slackCalls('chat.postMessage')[1]['text'])->toContain('<https://acme.slack.com/docs/F1|Read the full answer>')
        ->and(slackCalls('canvases.create')[1])->toMatchArray(['title' => 'Plan'])
        ->and(slackCalls('canvases.access.set')[0]['channel_ids'])->toBe(['C1']);
});

it('previews links to its own workspace only', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Invoices <all>', 'slug' => 'invoices', 'description' => 'Sends them']);
    $other = Workspace::factory()->create();
    $theirs = Workflow::query()->create(['workspace_id' => $other->id, 'name' => 'Secret', 'slug' => 'secret']);
    $link = fn (string $workspace, string $path): array => ['domain' => 'app.example.test', 'url' => "https://app.example.test/{$workspace}/{$path}"];

    slackEvent($this, ['type' => 'link_shared', 'channel' => 'C1', 'message_ts' => '9.0', 'links' => [
        $link($this->workspace->id, "workflows/{$workflow->id}"), $link($this->workspace->id, "agents/{$this->agents[0]->id}"),
        $link($other->id, "workflows/{$theirs->id}"), $link($this->workspace->id, "workflows/{$theirs->id}"),
        ['url' => "https://evil.test/{$this->workspace->id}/workflows/{$workflow->id}"],
    ]]);

    $unfurls = slackCalls('chat.unfurl')[0]['unfurls'];
    expect($unfurls)->toHaveCount(2)->and(json_encode($unfurls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))->toContain('Invoices &lt;all&gt;')->toContain('Playbook · Draft')->not->toContain('Secret');
});

it('works in Slack\'s Agents panel: prompts, thinking, a title, and each chat apart', function (): void {
    RuntimeAgent::fake(['One.', 'Two.']);
    foreach (['10.0', '20.0'] as $thread) {
        slackEvent($this, ['type' => 'assistant_thread_started', 'assistant_thread' => ['user_id' => 'U1', 'channel_id' => 'D1', 'thread_ts' => $thread]]);
        slackEvent($this, ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'ts' => "{$thread}1", 'thread_ts' => $thread, 'text' => "Question in {$thread}"]);
    }

    expect(slackCalls('assistant.threads.setSuggestedPrompts'))->toHaveCount(2)
        ->and(slackCalls('assistant.threads.setStatus')[0])->toMatchArray(['channel_id' => 'D1', 'thread_ts' => '10.0'])
        ->and(slackCalls('assistant.threads.setTitle')[1]['title'])->toBe('Question in 20.0')
        ->and(array_column(slackCalls('chat.postMessage'), 'thread_ts'))->toBe(['10.0', '20.0'])
        ->and(AgentConversation::query()->count())->toBe(2);
});

it('answers a slash command in a thread of its own, switches agents with it, and explains itself', function (): void {
    RuntimeAgent::fake(['Two orders.', 'Anything else?']);
    $command = function (string $text, string $trigger) {
        $fields = ['command' => '/agent1o1', 'text' => $text, 'user_id' => 'U1', 'team_id' => 'T1', 'channel_id' => 'C1', 'trigger_id' => $trigger];
        $body = http_build_query($fields);
        $at = time();

        return $this->call('POST', route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), $fields, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $this->secret)], $body)->assertOk()->assertJsonPath('response_type', 'ephemeral');
    };

    expect($command('help', 't0')->json('text'))->toContain('/agent1o1 use Sales bot')->and(AgentConversation::query()->count())->toBe(0);
    expect($command('orders today?', 't1')->json('text'))->toBe('On it: orders today?')
        ->and(slackCalls('chat.postMessage')[0])->toMatchArray(['channel' => 'C1', 'text' => 'Two orders.'])
        ->and(slackCalls('chat.postMessage')[0])->not->toHaveKey('thread_ts');

    slackEvent($this, ['type' => 'message', 'channel_type' => 'channel', 'channel' => 'C1', 'ts' => '1701.0', 'thread_ts' => '1700.1', 'text' => 'thanks']);
    expect(AgentConversation::query()->count())->toBe(1)->and(slackCalls('chat.postMessage')[1]['thread_ts'])->toBe('1700.1');

    $this->email = $this->workspace->owner->email;
    $command('use Sales bot', 't2');
    expect(AgentPlaceChoice::query()->sole()->agent_id)->toBe($this->agents[1]->id);
});

it('lets a member decide an agent\'s held action from the Slack thread, once the account allows it', function (): void {
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    FakeActionTool::$ran = [];
    $this->patchJson("{$this->api}/channels/accounts/{$this->account->id}", ['allow_chat_approvals' => true])->assertOk()->assertJsonPath('data.account.allow_chat_approvals', true);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['text' => 'hi']), 'Waiting for approval.', 'Sent it.']);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> send the note']);
    $approval = Approval::query()->sole();
    $card = collect(slackCalls('chat.postMessage'))->first(fn (array $call): bool => str_starts_with($call['text'], 'Approval needed'));
    expect(json_encode($card['blocks'] ?? []))->toContain("agent:approve:{$approval->id}");

    $press = function (string $user, string $trigger) use ($approval): void {
        $payload = (string) json_encode(['type' => 'block_actions', 'trigger_id' => $trigger, 'user' => ['id' => $user], 'container' => ['channel_id' => 'C1', 'thread_ts' => '1.0'], 'actions' => [['action_id' => 'a', 'value' => "agent:approve:{$approval->id}"]]]);
        $body = 'payload='.urlencode($payload);
        $at = time();
        $this->call('POST', route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['payload' => $payload], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $this->secret)], $body)->assertOk();
    };

    $press('U1', 'tr1');
    expect($approval->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(last(slackCalls('chat.postMessage'))['text'])->toBe('That approval isn\'t yours to decide.');

    $this->email = $this->workspace->owner->email;
    $press('U2', 'tr2');
    expect($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->decision_channel)->toBe('slack')
        ->and(FakeActionTool::$ran)->toHaveCount(1);
});

it('points to the app for an agent\'s held action when the account doesn\'t allow chat approvals', function (): void {
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['text' => 'hi']), 'Waiting for approval.']);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> send the note']);

    $card = collect(slackCalls('chat.postMessage'))->first(fn (array $call): bool => str_starts_with($call['text'], 'Approval needed'));
    expect($card['text'])->toContain('Approve or decline in the app: ')->toContain("/{$this->workspace->id}/approvals")
        ->and(json_encode($card['blocks'] ?? []))->not->toContain('agent:approve:');
});

it('asks the agent\'s question in the thread and takes a typed reply as the answer', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which plan?', 'options' => ['Basic', 'Pro']]), 'Let me know.', 'Going with Pro.']);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> upgrade me']);

    $question = collect(slackCalls('chat.postMessage'))->first(fn (array $call): bool => str_starts_with($call['text'], 'Which plan?'));
    $approval = Approval::query()->sole();
    expect($question['text'])->toContain('2. Pro')
        ->and(json_encode($question['blocks'] ?? []))->toContain("agent:answer:{$approval->id}:1");

    slackEvent($this, ['type' => 'message', 'channel' => 'C1', 'thread_ts' => '1.0', 'ts' => '1.1', 'text' => '2']);

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(last(slackCalls('chat.postMessage'))['text'])->toBe('Going with Pro.');
});

it('knows a Slack sender is a member by their Slack email, without a link code', function (): void {
    RuntimeAgent::fake(['Hi.', 'Hi again.']);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> hello']);
    expect(ChannelIdentity::query()->sole()->user_id)->toBeNull();

    $this->email = $this->workspace->owner->email;
    Cache::flush();
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '2.0', 'text' => '<@UBOT> hello again']);

    expect(ChannelIdentity::query()->sole()->user_id)->toBe($this->workspace->owner_id);
});

it('lets a second agent answer only in the channels it is given, with the default one everywhere else', function (): void {
    RuntimeAgent::fake(['From support.', 'From sales.']);
    $deploy = fn (array $body) => $this->postJson("{$this->api}/agents/{$this->agents[1]->id}/deployments", ['channel_account_id' => $this->account->id, ...$body]);

    $deploy([])->assertStatus(422);
    $scoped = $deploy(['places' => ['C2']])->assertCreated()->assertJsonPath('data.deployment.places', ['C2'])->assertJsonPath('data.deployment.is_default', false)->json('data.deployment.id');
    $deploy(['places' => ['C2']])->assertStatus(422);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> hello']);
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C2', 'ts' => '2.0', 'text' => '<@UBOT> pricing?']);

    expect(AgentConversation::query()->oldest('id')->pluck('agent_id')->all())->toBe([$this->agents[0]->id, $this->agents[1]->id]);

    $default = $this->account->refresh()->destination_id;
    $this->deleteJson("{$this->api}/agent-deployments/{$default}")->assertStatus(422);
    $this->deleteJson("{$this->api}/agent-deployments/{$scoped}")->assertNoContent();
    $this->deleteJson("{$this->api}/agent-deployments/{$default}")->assertNoContent();
});

it('keeps the default agent when a scoped one is removed, and reaches a replacement default from existing threads', function (): void {
    RuntimeAgent::fake(['One.', 'Two.', 'Three.']);
    $deploy = fn (Agent $agent, array $body = []) => $this->postJson("{$this->api}/agents/{$agent->id}/deployments", ['channel_account_id' => $this->account->id, ...$body]);

    $default = $this->account->refresh()->destination_id;
    $scoped = $deploy($this->agents[1], ['places' => ['C2']])->assertCreated()->json('data.deployment.id');
    $this->deleteJson("{$this->api}/agent-deployments/{$scoped}")->assertNoContent();

    expect($this->account->refresh()->destination)->toBe('agent')->and($this->account->destination_id)->toBe($default);

    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> hello']);
    $this->deleteJson("{$this->api}/agent-deployments/{$default}")->assertNoContent();
    $replacement = $deploy($this->agents[1])->assertCreated()->json('data.deployment.id');
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '2.0', 'thread_ts' => '1.0', 'text' => '<@UBOT> hello again']);

    expect(ChannelConversation::query()->count())->toBe(1)
        ->and(AgentConversation::query()->oldest('id')->pluck('agent_id')->all())->toBe([$this->agents[0]->id, $this->agents[1]->id])
        ->and($this->account->refresh()->destination_id)->toBe($replacement);
});

it('leaves an agent\'s pending approvals alone when its permanent deletion is refused', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which plan?', 'options' => ['Basic', 'Pro']]), 'Let me know.']);
    slackEvent($this, ['type' => 'app_mention', 'channel' => 'C1', 'ts' => '1.0', 'text' => '<@UBOT> upgrade me']);
    $this->postJson("{$this->api}/agents/{$this->agents[1]->id}/deployments", ['channel_account_id' => $this->account->id, 'places' => ['C2']])->assertCreated();
    Event::fake([ApprovalResolved::class]);

    $this->deleteJson("{$this->api}/agents/{$this->agents[0]->id}")->assertNoContent();
    $this->deleteJson("{$this->api}/agents/{$this->agents[0]->id}/force")->assertStatus(422);

    expect(Approval::query()->sole()->status)->toBe(ApprovalStatus::Pending);
    Event::assertNotDispatched(ApprovalResolved::class);
});
