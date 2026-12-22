<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\TriggerType;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Ai\ModelCatalog;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    config()->set('channels.slack', ['client_id' => 'cid', 'client_secret' => 'csecret', 'signing_secret' => str_repeat('p', 32), 'scopes' => 'chat:write']);
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    Http::fake([
        'slack.com/api/auth.test' => Http::response(['ok' => true, 'team_id' => 'T1', 'team' => 'Acme', 'user_id' => 'UBOT']),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '1700.5']),
        'slack.com/api/conversations.list*' => Http::response(['ok' => true, 'channels' => [['id' => 'C1', 'name' => 'ops', 'is_member' => true], ['id' => 'C2', 'name' => 'finance', 'is_private' => true, 'is_member' => false]]]),
    ]);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Ops Reporter', 'instructions' => 'Summarise the week.'])->json('data.agent.id'));
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $this->account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'slack', 'credentials' => ['bot_token' => 'xoxb-1', 'signing_secret' => str_repeat('s', 32)]])->json('data.account.id'));
    $this->deployment = $this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated()->json('data.deployment.id');
});

it('lists the channels a Slack account can post in', function (): void {
    $this->getJson("{$this->api}/channels/accounts/{$this->account->id}/places")->assertOk()
        ->assertJsonPath('data.places.0.name', '#ops')->assertJsonPath('data.places.1.type', 'private_channel')->assertJsonPath('data.places.1.is_member', false);
});

it('posts a triggered agent reply in the chosen channel and threads on it so replies carry on', function (): void {
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'agent', 'target_id' => $this->agent->id, 'type' => TriggerType::Webhook, 'config' => ['prompt' => 'Summarise the week.', 'post_to' => ['deployment_id' => $this->deployment, 'place' => 'C1']], 'created_by' => $this->workspace->owner_id]);
    RuntimeAgent::fake(['Last week: 12 runs, all green.']);

    resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, [], 'e1'));

    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'chat.postMessage') && $request['channel'] === 'C1' && $request['text'] === 'Last week: 12 runs, all green.' && ! isset($request['thread_ts']));
    $channel = ChannelConversation::query()->sole();
    expect($channel->thread_key)->toBe('C1:1700.5')
        ->and($channel->context)->toBe(['channel' => 'C1', 'thread_ts' => '1700.5'])
        ->and(AgentConversation::query()->sole()->channel_conversation_id)->toBe($channel->id);
});

it('answers in the app when the trigger names a deployment that is paused', function (): void {
    $this->patchJson("{$this->api}/agent-deployments/{$this->deployment}", ['status' => 'paused'])->assertOk();
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'agent', 'target_id' => $this->agent->id, 'type' => TriggerType::Webhook, 'config' => ['post_to' => ['deployment_id' => $this->deployment, 'place' => 'C1']], 'created_by' => $this->workspace->owner_id]);
    RuntimeAgent::fake(['Done.']);

    resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, [], 'e2'));

    Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'chat.postMessage'));
    expect(ChannelConversation::query()->count())->toBe(0)->and(AgentConversation::query()->sole()->channel_conversation_id)->toBeNull();
});

it('saves where an agent trigger posts, and refuses another agent\'s channel', function (): void {
    $other = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Other', 'instructions' => 'Help.'])->json('data.agent.id'));
    $othersDeployment = AgentDeployment::query()->create(['workspace_id' => $this->workspace->id, 'agent_id' => $other->id, 'channel_account_id' => $this->account->id, 'status' => 'active', 'created_by' => $this->workspace->owner_id])->id;
    $store = fn (string $deployment) => $this->postJson("{$this->api}/triggers", ['target_type' => 'agent', 'target_id' => $this->agent->id, 'type' => 'webhook', 'config' => ['post_to' => ['deployment_id' => $deployment, 'place' => 'C1']]]);

    $store($othersDeployment)->assertJsonValidationErrors('config.post_to.deployment_id');
    $trigger = $store($this->deployment)->assertCreated()->json('data.trigger.id');

    $this->patchJson("{$this->api}/triggers/{$trigger}", ['config' => ['post_to' => ['deployment_id' => $othersDeployment, 'place' => 'C1']]])->assertJsonValidationErrors('config.post_to.deployment_id');
});
