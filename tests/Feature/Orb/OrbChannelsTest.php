<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Orb\MessageKind;
use App\Jobs\Channels\SendChannelMessageJob;
use App\Jobs\Channels\SendPushJob;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\Device;
use App\Models\Orb\Message;
use App\Models\Orb\Rule;
use App\Models\Orb\Thread;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\ChannelOutbox;
use App\Services\Orb\Delivery\ChannelCards;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;
use Tests\Fakes\FakeChannelDriver;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    $this->driver = new FakeChannelDriver;
    $driver = $this->driver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): FakeChannelDriver => $driver);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
    $this->account = ChannelAccount::query()->findOrFail($this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->json('data.account.id'));
    ChannelIdentity::query()->create(['account_id' => $this->account->id, 'external_user_id' => 'owner-tg', 'user_id' => $this->workspace->owner_id, 'linked_at' => now()]);
    $this->say = fn (string $id, array $message) => $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => $id, 'from' => 'owner-tg', 'chat' => 'chat-owner', 'text' => '', ...$message]]], ['X-Fake-Signature' => 'ok'])->assertOk();
});

it('sends a decision card to the channel with Allow once and Decline buttons, and a button press decides it', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com', '_recommendation' => 'Sam is waiting on it.']), 'Waiting on you.', 'Sent it.']);

    ($this->say)('e1', ['text' => 'Send Sam the note']);

    $approval = Approval::query()->sole();
    $card = collect($this->driver->sent)->first(fn (array $sent): bool => isset($sent['buttons']));
    expect($card['text'])->toContain('Decision needed: Run send_note')->toContain('To: sam@acme.com')->toContain('Orb recommends: Sam is waiting on it.')
        ->and($card['buttons'])->toBe(["orb:allow:{$approval->id}", "orb:decline:{$approval->id}"]);

    ($this->say)('e2', ['button' => "orb:allow:{$approval->id}"]);

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->decision_channel)->toBe('telegram')
        ->and(FakeActionTool::$ran)->toBe(['send_note'])
        ->and(array_column($this->driver->sent, 'text'))->toContain('Allowed once: Run send_note', 'Sent it.');

    ($this->say)('e3', ['button' => "orb:decline:{$approval->id}"]);
    expect(array_column($this->driver->sent, 'text'))->toContain('That decision was already made: Run send_note');
});

it('adds an Always allow button when a rule is offered, and saves the rule on a press or a typed answer', function (array $answer): void {
    config()->set('orb.offer_rule_after', 1);
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.', 'Sent it.', new ToolCall('call_2', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.', 'Sent it.']);
    ($this->say)('e1', ['text' => 'Send Sam the note']);
    ($this->say)('e2', ['text' => 'Allow once']);
    $this->travel(1)->minutes();
    ($this->say)('e3', ['text' => 'Send Sam another']);

    $approval = Approval::query()->where('status', ApprovalStatus::Pending)->sole();
    $card = collect($this->driver->sent)->last(fn (array $sent): bool => isset($sent['buttons']));
    expect($card['text'])->toContain('Always allow it?')
        ->and($card['buttons'])->toBe(["orb:allow:{$approval->id}", "orb:always:{$approval->id}", "orb:decline:{$approval->id}"]);

    ($this->say)('e4', array_map(fn (string $value): string => str_replace('ID', $approval->id, $value), $answer));

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(Rule::query()->sole()->recipients)->toBe(['sam@acme.com'])
        ->and(array_column($this->driver->sent, 'text'))->toContain('Allowed, and Orb won\'t ask next time: Run send_note');
})->with(['a press' => [['button' => 'orb:always:ID']], 'typed' => [['text' => 'Always allow']]]);

it('takes a typed "decline" for the latest card, and keeps other members\' cards out of reach', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.', 'Okay, I won\'t.']);
    ($this->say)('e1', ['text' => 'Send Sam the note']);

    ($this->say)('e2', ['text' => 'Decline']);
    expect(Approval::query()->sole()->status)->toBe(ApprovalStatus::Rejected)->and(FakeActionTool::$ran)->toBe([]);

    $other = User::factory()->create();
    $theirs = Approval::query()->create(['workspace_id' => $this->workspace->id, 'source' => 'orb_action', 'title' => 'Theirs', 'approver_ids' => [$other->id], 'requested_at' => now()]);
    ($this->say)('e3', ['button' => "orb:allow:{$theirs->id}"]);

    expect($theirs->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(array_column($this->driver->sent, 'text'))->toContain('That decision isn\'t yours to make.');
});

it('routes decisions to the conversation the member chose, and pushes them to their phone', function (): void {
    Bus::fake([SendPushJob::class]);
    config()->set('channels.push.fcm', ['project_id' => 'proj', 'service_account' => json_encode(['client_email' => 'push@proj.iam.gserviceaccount.com', 'private_key' => 'unused'])]);
    Device::query()->create(['user_id' => $this->workspace->owner_id, 'platform' => 'android', 'push_token' => 'tok-1']);
    RuntimeAgent::fake(['Hi.', new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.']);
    ($this->say)('e0', ['text' => 'Hello']);
    $conversation = ChannelConversation::query()->sole();

    $this->getJson("{$this->base}/settings/delivery")->assertOk()->assertJsonPath('data.conversations.0.id', $conversation->id)->assertJsonPath('data.routes.decision', null);
    $this->putJson("{$this->base}/settings/delivery", ['routes' => ['decision' => fake()->uuid(), 'task_update' => null]])->assertUnprocessable();
    $this->putJson("{$this->base}/settings/delivery", ['routes' => ['decision' => $conversation->id, 'task_update' => null]])->assertOk()->assertJsonPath('data.routes.decision', $conversation->id);

    $sentBefore = count($this->driver->sent);
    $this->postJson("{$this->base}/messages", ['text' => 'Send Sam the note'])->assertCreated();

    $approval = Approval::query()->sole();
    expect(array_slice($this->driver->sent, $sentBefore))->toHaveCount(1)
        ->and($this->driver->sent[$sentBefore]['buttons'] ?? null)->toBe(["orb:allow:{$approval->id}", "orb:decline:{$approval->id}"]);
    Bus::assertDispatched(SendPushJob::class, fn (SendPushJob $job): bool => $job->message->link === "agent1o1://orb/decisions/{$approval->id}" && $job->message->title === 'Orb needs your decision');
});

it('links a Telegram account from a one-tap start link', function (): void {
    $this->account->update(['settings' => ['username' => 'acme_orb_bot']]);
    $code = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/link-code")->assertOk()
        ->assertJsonPath('data.links.0.kind', 'telegram')
        ->json('data.code');
    expect($this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/link-code")->json('data.links.0.url'))->toStartWith('https://t.me/acme_orb_bot?start=');

    $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => 'n1', 'from' => 'new-tg', 'chat' => 'chat-new', 'text' => "/start {$code}"]]], ['X-Fake-Signature' => 'ok'])->assertOk();

    expect(ChannelIdentity::query()->where('external_user_id', 'new-tg')->value('user_id'))->toBe($this->workspace->owner_id);
});

it('treats each person in a shared chat as themselves, never as whoever spoke first', function (): void {
    RuntimeAgent::fake(['Hi owner.']);
    $speak = fn (string $id, string $from, string $text) => $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => $id, 'from' => $from, 'chat' => 'chat-shared', 'text' => $text]]], ['X-Fake-Signature' => 'ok'])->assertOk();

    $speak('s1', 'owner-tg', 'Hello');
    $speak('s2', 'stranger-tg', 'Send Sam the note');

    expect(Message::query()->where('content', 'Send Sam the note')->exists())->toBeFalse()
        ->and(Approval::query()->count())->toBe(0)
        ->and(array_column($this->driver->sent, 'text'))->toContain('Link your account first: in the app, open Settings → Channels, get a code, and send "link CODE" here.');
});

it('stops sending to a chat once its member is unlinked, even for work queued before and a later link to someone else', function (): void {
    RuntimeAgent::fake(['Hi there.']);
    ($this->say)('u1', ['text' => 'Hello']);
    $conversation = ChannelConversation::query()->sole();
    $identity = $conversation->identity;
    $sent = count($this->driver->sent);
    Queue::fake();

    $queued = resolve(ChannelOutbox::class)->send($conversation, new OutgoingMessage('Your brief is ready.'), 'unlink-test', $this->workspace->owner_id);
    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/channels/identities/{$identity->id}")->assertOk();
    $other = User::factory()->create();
    $identity->forceFill(['user_id' => $other->id, 'linked_at' => now()])->save();
    app()->call([new SendChannelMessageJob($queued->id), 'handle']);

    expect($queued->refresh()->status)->toBe(ChannelMessageStatus::Failed)
        ->and(count($this->driver->sent))->toBe($sent)
        ->and(Thread::query()->where('user_id', $this->workspace->owner_id)->whereNotNull('reply_to_conversation_id')->exists())->toBeFalse();
});

it('refuses a button press from someone who is no longer a member but whose chat is still linked', function (): void {
    $gone = User::factory()->create();
    ChannelIdentity::query()->create(['account_id' => $this->account->id, 'external_user_id' => 'gone-tg', 'user_id' => $gone->id, 'linked_at' => now()]);
    $theirs = Approval::query()->create(['workspace_id' => $this->workspace->id, 'source' => 'orb_action', 'title' => 'Send it', 'approver_ids' => [$gone->id], 'requested_at' => now()]);

    ($this->say)('g1', ['from' => 'gone-tg', 'chat' => 'chat-gone', 'button' => "orb:allow:{$theirs->id}"]);

    expect($theirs->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(array_column($this->driver->sent, 'text'))->toContain('That decision isn\'t yours to make.');
});

it('leaves a decision alone when "allow" is typed in a chat that never showed its card', function (): void {
    RuntimeAgent::fake(['Allow what?']);
    $unseen = Approval::query()->create(['workspace_id' => $this->workspace->id, 'source' => 'orb_action', 'title' => 'Unseen', 'approver_ids' => [$this->workspace->owner_id], 'requested_at' => now()]);

    ($this->say)('u1', ['text' => 'Allow']);

    expect($unseen->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(array_column($this->driver->sent, 'text'))->toContain('Allow what?');
});

it('puts the safety warning ahead of the recipients and content, so a cut-off card keeps it', function (): void {
    $message = new Message(['kind' => MessageKind::Decision, 'content' => 'Send', 'card' => ['title' => 'Send', 'recipients' => ['sam@acme.com'], 'content' => str_repeat('a', 2000), 'safety' => ['level' => 'block', 'reasons' => ['Nobody asked for this.']]]]);

    expect(mb_substr(resolve(ChannelCards::class)->render($message, 4000)->text, 0, 200))->toContain('Safety check: Nobody asked for this.');
});
