<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Orb\ReplyWatchStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Artifacts\Artifact;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Message;
use App\Models\Orb\ReplyWatch;
use App\Models\Orb\Thread;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\OrbToolbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\ToolNameResolver;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->orb = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
    $this->connect = fn (string $app): ConnectorCredential => ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', $app)->sole()->id, 'created_by' => $this->workspace->owner_id, 'scope' => ConnectorCredentialScope::Personal, 'name' => $app, 'data' => ['access_token' => 'tok'], 'expires_at' => now()->addWeeks(2)]);
});

it('reminds the member once when nobody replied in time, and stays quiet when someone did', function (string $app, callable $mail): void {
    ($this->connect)($app);
    $theirs = false;
    Http::fake(function () use ($mail, &$theirs) {
        return Http::response($mail($theirs));
    });
    RuntimeAgent::fake([new ToolCall('w1', 'watch_for_reply', ['thread_id' => 't1', 'subject' => 'Quote', 'days' => 2, 'note' => 'Big deal']), new ToolCall('w2', 'watch_for_reply', ['thread_id' => 't2', 'days' => 3]), 'Watching both.']);
    $this->postJson("{$this->orb}/messages", ['text' => 'Tell me if Sam does not answer'])->assertCreated();
    $this->getJson("{$this->orb}/reply-watches")->assertOk()->assertJsonCount(2, 'data.watches')->assertJsonPath('data.watches.0.subject', 'Quote');

    $this->artisan('orb:check-reply-watches')->assertSuccessful();
    expect(ReplyWatch::query()->where('status', ReplyWatchStatus::Waiting)->count())->toBe(2);

    $this->travel(49)->hours();
    $this->artisan('orb:check-reply-watches')->assertSuccessful();
    $this->artisan('orb:check-reply-watches')->assertSuccessful();
    expect(Message::query()->where('content', 'like', 'Nobody has replied%')->pluck('content')->all())->toBe(['Nobody has replied to "Quote" yet. Your note: Big deal Want me to write a nudge?']);

    $theirs = true;
    $this->travel(1)->days();
    $this->artisan('orb:check-reply-watches')->assertSuccessful();
    expect(ReplyWatch::query()->orderBy('mail_thread_id')->pluck('status')->all())->toBe([ReplyWatchStatus::Reminded, ReplyWatchStatus::Replied])
        ->and(Message::query()->where('content', 'like', 'Nobody has replied%')->count())->toBe(1);
})->with([
    'gmail' => ['gmail', fn (bool $theirs): array => ['messages' => [['internalDate' => (string) now()->getTimestampMs(), 'labelIds' => [$theirs ? 'INBOX' : 'SENT']], ['internalDate' => '1000', 'labelIds' => ['INBOX']]]]],
    'outlook' => ['outlook', fn (bool $theirs): array => ['mail' => 'me@acme.test', 'value' => [['isDraft' => false, 'receivedDateTime' => now()->toIso8601String(), 'from' => ['emailAddress' => ['address' => $theirs ? 'sam@client.test' : 'ME@acme.test']]]]]],
]);

it('only watches with their own mailbox connected, and stops on request', function (): void {
    RuntimeAgent::fake([new ToolCall('w1', 'watch_for_reply', ['thread_id' => 't1']), 'Connect your mail first.']);
    $this->postJson("{$this->orb}/messages", ['text' => 'Watch it'])->assertCreated();
    expect(ReplyWatch::query()->count())->toBe(0);

    ($this->connect)('gmail');
    $watch = ReplyWatch::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'mail_thread_id' => 't1', 'remind_at' => now()->addDay()]);
    $this->deleteJson("{$this->orb}/reply-watches/{$watch->id}")->assertNoContent();
    $this->deleteJson("{$this->orb}/reply-watches/{$watch->id}")->assertNotFound();
});

it('makes Word, Excel and PDF files', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    RuntimeAgent::fake([new ToolCall('f1', 'create_file', ['filename' => 'plan.docx', 'content' => '# Plan']), new ToolCall('f2', 'create_file', ['filename' => 'costs.xlsx', 'content' => '[["Item","Cost"],["Rent",10]]']), 'Both are ready.']);
    $this->postJson("{$this->orb}/messages", ['text' => 'Make the files'])->assertCreated();

    expect(Artifact::query()->orderBy('filename')->pluck('kind')->map->value->all())->toBe(['sheet', 'document']);
});

it('keeps nothing from a private chat and forgets it after a day', function (): void {
    Memory::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'scope' => "orb:{$this->workspace->id}", 'key' => 'dog', 'value' => 'Rex', 'type' => 'fact']);
    RuntimeAgent::fake(['Understood.', new ToolCall('s1', 'search_chats', ['query' => 'surprise']), 'Nothing.', 'Hello.']);
    $this->postJson("{$this->orb}/threads", [])->assertUnprocessable();
    $private = $this->postJson("{$this->orb}/threads", ['private' => true])->assertCreated()->assertJsonPath('data.thread.kind', 'private')->json('data.thread.id');
    $this->postJson("{$this->orb}/messages", ['text' => 'Plan a surprise party', 'topic_id' => $private])->assertCreated();

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'This chat is private') && ! str_contains($prompt->agent->instructions(), 'Rex'));
    $tools = array_map(ToolNameResolver::resolve(...), resolve(OrbToolbox::class)->tools(Turn::query()->with('session')->sole()));
    expect($tools)->toBe(['search_knowledge', 'read_knowledge', 'use_skill']);

    $this->postJson("{$this->orb}/messages", ['text' => 'What did I say about a surprise?'])->assertCreated();
    expect(json_encode(Message::query()->latest('id')->value('content')))->not->toContain('party');
    $found = App\Models\Runtime\Message::query()->whereNotNull('tool_results')->sole()->tool_results;
    expect(json_encode($found))->not->toContain('surprise party');

    $this->getJson("{$this->orb}/threads/{$private}/messages")->assertSuccessful()->assertJsonPath('data.0.content', 'Understood.');
    $reply = Message::query()->where('thread_id', $private)->latest('id')->value('id');

    $this->travel(25)->hours();
    $this->postJson("{$this->orb}/messages", ['text' => 'Still there?', 'topic_id' => $private])->assertClientError();
    $this->getJson("{$this->orb}/threads/{$private}/messages")->assertNotFound();
    $this->patchJson("{$this->orb}/threads/{$private}", ['title' => 'Keep this'])->assertNotFound();
    $this->postJson("{$this->orb}/messages/{$reply}/feedback", ['rating' => 'up'])->assertNotFound();
    $this->getJson("{$this->orb}/threads")->assertJsonCount(1, 'data.threads');
    $this->artisan('orb:forget-private-chats')->assertSuccessful();
    expect(Thread::query()->find($private))->toBeNull()
        ->and(Session::query()->where('host_id', $private)->exists())->toBeFalse()
        ->and(Message::query()->where('content', 'Plan a surprise party')->exists())->toBeFalse();
});
