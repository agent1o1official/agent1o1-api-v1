<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Role;
use App\Events\Orb\MessageCreated;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelIdentity;
use App\Models\Orb\Message;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use App\Services\Orb\Threads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDriver;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create(['name' => 'Acme']);
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
});

it('takes a message from the app into the main thread, runs Orb on Runtime, and delivers the answer live', function (): void {
    Event::fake([MessageCreated::class]);
    RuntimeAgent::fake(['Hi! Your day is clear.']);

    $this->postJson("{$this->base}/messages", ['text' => 'What is on today?'])->assertCreated()->assertJsonPath('data.message.role', 'user');

    $thread = Thread::query()->sole();
    $session = Session::query()->sole();
    expect($thread->kind)->toBe(ThreadKind::Main)
        ->and($session->host)->toBe('orb')
        ->and($session->host_id)->toBe($thread->id)
        ->and($thread->messages()->where('role', MessageRole::Orb)->value('content'))->toBe('Hi! Your day is clear.');

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), "{$this->workspace->owner->name}'s assistant in the workspace \"Acme\""));
    Event::assertDispatchedTimes(MessageCreated::class, 2);
    Event::assertDispatched(MessageCreated::class, fn (MessageCreated $event): bool => $event->message['role'] === 'orb' && $event->broadcastOn()[0]->name === "private-orb.{$this->workspace->owner_id}");

    $this->postJson("{$this->base}/messages", ['text' => 'And tomorrow?']);
    expect(Thread::query()->count())->toBe(1)->and(Session::query()->count())->toBe(1);

    $this->getJson("{$this->base}/threads/{$thread->id}/messages")->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.3.content', 'What is on today?');
});

it('keeps topics as their own threads, owned by their member, with the main thread kept for good', function (): void {
    RuntimeAgent::fake(['Noted.', 'Sure.']);

    $topic = $this->postJson("{$this->base}/threads", ['title' => 'Hiring', 'notes' => 'Two roles open'])->assertCreated()->json('data.thread.id');
    $this->postJson("{$this->base}/messages", ['text' => 'Start with the designer role', 'topic_id' => $topic])->assertCreated();
    $this->postJson("{$this->base}/messages", ['text' => 'Hello'])->assertCreated();

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'the topic "Hiring"') && str_contains($prompt->agent->instructions(), 'Two roles open'));
    expect(Session::query()->count())->toBe(2);
    $this->getJson("{$this->base}/threads")->assertOk()->assertJsonPath('data.threads.0.kind', 'main')->assertJsonPath('data.threads.1.title', 'Hiring');

    $main = Thread::query()->where('kind', ThreadKind::Main)->sole();
    $this->patchJson("{$this->base}/threads/{$main->id}", ['archived' => true])->assertUnprocessable();
    $this->deleteJson("{$this->base}/threads/{$main->id}")->assertUnprocessable();
    $this->patchJson("{$this->base}/threads/{$topic}", ['archived' => true])->assertOk();
    $this->getJson("{$this->base}/threads")->assertJsonCount(1, 'data.threads');
    $this->postJson("{$this->base}/messages", ['text' => 'back to it', 'topic_id' => $topic])->assertForbidden();

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->getJson("{$this->base}/threads/{$main->id}/messages")->assertNotFound();
    $this->deleteJson("{$this->base}/threads/{$topic}")->assertNotFound();

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->postJson("{$this->base}/messages", ['text' => 'hi'])->assertForbidden();
});

it('answers a linked member on the channel they wrote from, ignores strangers, and tells them how to link on an account pointed at Orb', function (): void {
    $driver = new FakeChannelDriver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): FakeChannelDriver => $driver);
    RuntimeAgent::fake(['Your next meeting is at 3pm.']);
    $account = ChannelAccount::query()->findOrFail($this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->json('data.account.id'));
    ChannelIdentity::query()->create(['account_id' => $account->id, 'external_user_id' => 'owner-tg', 'user_id' => $this->workspace->owner_id, 'linked_at' => now()]);
    $say = fn (string $id, string $from, string $text) => $this->postJson(route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]), ['messages' => [['id' => $id, 'from' => $from, 'chat' => "chat-{$from}", 'text' => $text]]], ['X-Fake-Signature' => 'ok'])->assertOk();

    $say('e1', 'owner-tg', 'When is my next meeting?');
    $say('e2', 'stranger', 'hello?');
    $account->update(['destination' => 'orb']);
    $say('e3', 'stranger', 'hello again?');

    expect(Message::query()->where('role', MessageRole::User)->value('source'))->toBe('telegram')
        ->and(array_column($driver->sent, 'text'))->sequence(
            fn ($text) => $text->toBe('Your next meeting is at 3pm.'),
            fn ($text) => $text->toContain('Link your account first'),
        );
});

it('says so in the thread when Orb could not answer', function (): void {
    config()->set('orb.model_catalog', 'missing-model');

    $this->postJson("{$this->base}/messages", ['text' => 'hello'])->assertCreated();

    $reply = Message::query()->where('role', MessageRole::Orb)->sole();
    expect($reply->failed)->toBeTrue()->and($reply->content)->not->toBe('');
});

it('leaves the thread untouched when a message is refused for credits', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'credits_monthly' => 0]);
    $thread = resolve(Threads::class)->main($this->workspace->id, $this->workspace->owner_id);
    $thread->forceFill(['reply_to_conversation_id' => null])->save();

    $this->postJson("{$this->base}/messages", ['text' => 'Hello?'])->assertStatus(402);

    expect($thread->messages()->count())->toBe(0)->and(Session::query()->count())->toBe(0);
});
