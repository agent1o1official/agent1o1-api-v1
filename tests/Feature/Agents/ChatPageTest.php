<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Artifacts\Artifact;
use App\Models\Billing\CreditGrant;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
    $this->agents = "/api/v1/workspaces/{$this->workspace->id}/agents";
    $this->agent = Agent::query()->findOrFail($this->postJson($this->agents, ['name' => 'Shop Helper', 'instructions' => 'Answer shop questions.'])->json('data.agent.id'));
    $this->postJson("{$this->agents}/{$this->agent->id}/versions")->assertCreated();
    $this->page = "{$this->agents}/{$this->agent->id}/chat-page";
});

it('puts an agent on a page of its own, whose visitor chats and sees the answer', function (): void {
    $this->getJson($this->page)->assertOk()->assertJsonPath('data.page', null)->assertJsonPath('data.suggested_slug', 'shop-helper');
    $this->postJson($this->page, ['slug' => 'admin'])->assertUnprocessable();
    $this->postJson($this->page, ['greeting' => 'Hi there!'])->assertCreated()->assertJsonPath('data.page.slug', 'shop-helper');
    $this->postJson($this->page, ['slug' => 'another'])->assertUnprocessable();

    $this->getJson('/api/v1/a/shop-helper')->assertOk()->assertJsonPath('data.page.title', 'Shop Helper')->assertJsonPath('data.page.greeting', 'Hi there!')->assertJsonPath('data.page.needs_password', false);
    $visitor = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->assertCreated()->json('data.visitor_token')];
    $this->getJson('/api/v1/a/shop-helper/conversation', $visitor)->assertOk()->assertJsonPath('data.messages', []);

    RuntimeAgent::fake(['We ship in 2 days.']);
    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'How fast do you ship?'], $visitor)->assertAccepted()
        ->assertJsonPath('data.messages.0.content', 'How fast do you ship?')->assertJsonPath('data.messages.1.role', 'agent')->assertJsonPath('data.messages.1.content', 'We ship in 2 days.')->assertJsonPath('data.status', 'idle');

    $other = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];
    $this->getJson('/api/v1/a/shop-helper/conversation', $other)->assertOk()->assertJsonPath('data.messages', []);
    $this->getJson('/api/v1/a/shop-helper/conversation', ['X-Visitor-Token' => 'forged'])->assertNotFound();

    $this->patchJson($this->page, ['slug' => 'shop', 'status' => 'paused'])->assertOk();
    $this->getJson('/api/v1/a/shop')->assertNotFound();
    $this->deleteJson($this->page)->assertNoContent();
    expect(AgentConversation::query()->whereNotNull('channel_conversation_id')->count())->toBe(0);
});

it('asks for the password, and asks again once it changes', function (): void {
    $this->postJson($this->page, ['password' => 'open sesame', 'greeting' => 'Secret'])->assertCreated()->assertJsonPath('data.page.settings.has_password', true);

    $this->getJson('/api/v1/a/shop-helper')->assertOk()->assertJsonPath('data.page.needs_password', true)->assertJsonPath('data.page.greeting', null);
    $this->postJson('/api/v1/a/shop-helper/conversation')->assertForbidden();
    $this->postJson('/api/v1/a/shop-helper/unlock', ['password' => 'wrong'])->assertUnprocessable();
    $access = ['X-Page-Access' => $this->postJson('/api/v1/a/shop-helper/unlock', ['password' => 'open sesame'])->assertOk()->json('data.access_token')];
    $this->postJson('/api/v1/a/shop-helper/conversation', [], $access)->assertCreated();

    $this->patchJson($this->page, ['password' => 'new words'])->assertOk();
    $this->postJson('/api/v1/a/shop-helper/conversation', [], $access)->assertForbidden();
});

it('shows the agent a visitor’s file, and shows it back only to them', function (): void {
    $this->postJson($this->page)->assertCreated();
    $visitor = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];
    RuntimeAgent::fake(['That is a scratch.']);

    $this->post('/api/v1/a/shop-helper/conversation/messages', ['attachments' => [UploadedFile::fake()->create('evil.html', 1, 'text/html')]], [...$visitor, 'Accept' => 'application/json'])->assertUnprocessable();
    $file = $this->post('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Is this damaged?', 'attachments' => [UploadedFile::fake()->image('box.png')]], [...$visitor, 'Accept' => 'application/json'])
        ->assertAccepted()->assertJsonPath('data.messages.0.attachments.0.name', 'box.png')->json('data.messages.0.attachments.0.id');

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1 && str_contains($prompt->prompt, 'box.png'));
    $this->get("/api/v1/a/shop-helper/conversation/attachments/{$file}", $visitor)->assertOk()->assertHeader('Content-Security-Policy', 'sandbox');
    $other = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];
    $this->get("/api/v1/a/shop-helper/conversation/attachments/{$file}", $other)->assertNotFound();
    expect(Artifact::query()->count())->toBe(1);

    $this->patchJson($this->page, ['allow_attachments' => false])->assertOk();
    $this->post('/api/v1/a/shop-helper/conversation/messages', ['attachments' => [UploadedFile::fake()->image('b.png')]], [...$visitor, 'Accept' => 'application/json'])->assertUnprocessable();
});

it('keeps visitors from setting off actions unless the page allows them, and stops at the day’s limit', function (): void {
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    $this->agent->update(['autonomy' => 'autopilot']);
    $this->postJson("{$this->agents}/{$this->agent->id}/versions")->assertCreated();
    $this->postJson($this->page, ['daily_message_limit' => 2])->assertCreated();
    $visitor = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];

    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'x@y.z']), 'I can only answer questions.', new ToolCall('c2', 'send_note', ['to' => 'x@y.z']), 'Sent.']);
    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Email them'], $visitor)->assertAccepted();
    expect(FakeActionTool::$ran)->toBe([])->and(Approval::query()->count())->toBe(0);

    $this->patchJson($this->page, ['allow_actions' => true])->assertOk();
    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Email them now'], $visitor)->assertAccepted();
    expect(FakeActionTool::$ran)->toBe(['send_note']);

    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Again'], $visitor)->assertTooManyRequests();
});

it('tells a visitor straight away when their last message is still being answered, or the assistant can\'t answer', function (): void {
    $this->postJson($this->page, [])->assertCreated();
    $visitor = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];
    Queue::fake();

    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Hello?'], $visitor)->assertAccepted();
    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Hello??'], $visitor)->assertConflict()->assertJsonPath('message', 'Still answering your last message.');

    resolve(UsagePeriods::class)->current($this->workspace)->forceFill(['credits_limit' => 0])->save();
    CreditGrant::query()->where('workspace_id', $this->workspace->id)->delete();
    $other = ['X-Visitor-Token' => $this->postJson('/api/v1/a/shop-helper/conversation')->json('data.visitor_token')];
    $this->postJson('/api/v1/a/shop-helper/conversation/messages', ['message' => 'Hi'], $other)->assertServiceUnavailable();
});
