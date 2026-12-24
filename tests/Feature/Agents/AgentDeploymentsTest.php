<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Agents\ConversationSource;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelSetting;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Prompts\AgentPrompt;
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
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Shop Helper', 'instructions' => 'Answer shop questions.'])->json('data.agent.id'));
    $this->account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->json('data.account.id'));
    $this->customer = fn (string $id, string $text) => $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => $id, 'from' => 'cust-1', 'chat' => 'chat-cust-1', 'name' => 'Ana', 'text' => $text]]], ['X-Fake-Signature' => 'ok'])->assertOk();
});

it('puts only a published agent on a free channel account, and frees the account when taken off', function (): void {
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertUnprocessable();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();

    $deployment = $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id, 'monthly_credit_limit' => 500])->assertCreated()
        ->assertJsonPath('data.deployment.channel.kind', 'telegram')->assertJsonPath('data.deployment.credits_this_month', 0)->json('data.deployment.id');
    expect($this->account->refresh()->destination)->toBe('agent')->and($this->account->destination_id)->toBe($deployment);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertUnprocessable();

    $this->deleteJson("{$this->api}/agent-deployments/{$deployment}")->assertNoContent();
    expect($this->account->refresh()->destination)->toBeNull();

    $this->account->update(['destination' => 'orb']);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertUnprocessable();
});

it('answers a customer on their channel, keeps their conversation going, and starts afresh on the new version after a quiet spell', function (): void {
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id, 'idle_minutes' => 60])->assertCreated();
    RuntimeAgent::fake(['We ship in 2 days.', 'Yes, returns are free.', 'Hello again!']);

    ($this->customer)('m1', 'How fast do you ship?');
    ($this->customer)('m2', 'Are returns free?');

    $conversation = AgentConversation::query()->sole();
    expect($conversation->source)->toBe(ConversationSource::Channel)
        ->and($conversation->user_id)->toBeNull()
        ->and(array_column($this->driver->sent, 'text'))->toBe(['We ship in 2 days.', 'Yes, returns are free.']);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'You are talking with a customer (Ana) on Telegram'));

    $this->patchJson("{$this->api}/agents/{$this->agent->id}", ['instructions' => 'Version two.'])->assertOk();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $conversation->update(['last_message_at' => now()->subHours(2)]);
    ($this->customer)('m3', 'Hi');

    expect(AgentConversation::query()->count())->toBe(2)
        ->and(AgentConversation::query()->latest('created_at')->latest('id')->first()?->version?->version)->toBe(2);
});

it('starts a new conversation when the customer asks for one, except while a person has it', function (): void {
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
    RuntimeAgent::fake(['We ship in 2 days.', 'Hello again!']);

    ($this->customer)('m0', '/start');
    ($this->customer)('m1', 'How fast do you ship?');
    ($this->customer)('m2', '/new');
    ($this->customer)('m3', 'Hi');

    $conversations = AgentConversation::query()->oldest('created_at')->oldest('id')->get();
    expect($conversations)->toHaveCount(2)
        ->and($conversations[0]->ended_at)->not->toBeNull()
        ->and($conversations[1]->ended_at)->toBeNull()
        ->and(array_column($this->driver->sent, 'text'))->toBe(['Hi! What would you like to ask? Send !new at any time to start a fresh conversation.', 'We ship in 2 days.', 'Starting fresh. What would you like to ask?', 'Hello again!']);

    $conversations[1]->update(['handed_off_at' => now()]);
    ($this->customer)('m4', '!new');
    ($this->customer)('m5', 'Is anyone there?');

    expect(array_last($this->driver->sent)['text'])->toBe('A person is helping you here, so this conversation stays open.')
        ->and(AgentConversation::query()->count())->toBe(2)
        ->and($conversations[1]->refresh()->ended_at)->toBeNull();
});

it('takes a plain "new" as the command on WhatsApp only', function (): void {
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
    RuntimeAgent::fake(['Hello.', 'New in stock?']);

    ($this->customer)('m1', 'Hi');
    ($this->customer)('m2', 'new');
    expect(AgentConversation::query()->sole()->ended_at)->toBeNull();

    $driver = $this->driver;
    resolve(ChannelManager::class)->extend('whatsapp', static fn (): FakeChannelDriver => $driver);
    $this->account->update(['kind' => 'whatsapp']);
    ($this->customer)('m3', ' New ');

    expect(AgentConversation::query()->sole()->ended_at)->not->toBeNull()
        ->and(array_last($this->driver->sent)['text'])->toBe('Starting fresh. What would you like to ask?');
});

it('stays silent while paused, and answers with the fallback message past the monthly limit', function (): void {
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $deployment = $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id, 'monthly_credit_limit' => 10, 'fallback_message' => 'We are closed for now.'])->json('data.deployment.id');
    RuntimeAgent::fake(['Sure.']);

    ($this->customer)('m1', 'Hello');
    Turn::query()->sole()->forceFill(['credits' => 25])->save();
    ($this->customer)('m2', 'Still there?');

    expect(array_column($this->driver->sent, 'text'))->toBe(['Sure.', 'We are closed for now.']);

    $this->patchJson("{$this->api}/agent-deployments/{$deployment}", ['status' => 'paused', 'monthly_credit_limit' => null])->assertOk()->assertJsonPath('data.deployment.status', 'paused');
    ($this->customer)('m3', 'Hello?');
    expect($this->driver->sent)->toHaveCount(2)->and(Turn::query()->count())->toBe(1);
});

it('holds a deployment with no limit of its own to the channel\'s platform default', function (): void {
    ChannelSetting::query()->create(['kind' => 'telegram', 'default_monthly_credits' => 10]);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id, 'fallback_message' => 'We are closed for now.'])
        ->assertCreated()->assertJsonPath('data.deployment.effective_monthly_credit_limit', 10);
    RuntimeAgent::fake(['Sure.']);

    ($this->customer)('m1', 'Hello');
    Turn::query()->sole()->forceFill(['credits' => 25])->save();
    ($this->customer)('m2', 'Still there?');

    expect(array_column($this->driver->sent, 'text'))->toBe(['Sure.', 'We are closed for now.']);
});

it('tells a customer how to carry on when the answer ran out of steps', function (): void {
    config()->set('runtime.max_steps', 1);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated();
    RuntimeAgent::fake([new ToolCall('call_1', 'unknown_tool', [])]);

    ($this->customer)('m1', 'How fast do you ship?');

    expect(array_column($this->driver->sent, 'text'))->toHaveCount(1)
        ->and($this->driver->sent[0]['text'])->toContain('Reply "continue"');
});
