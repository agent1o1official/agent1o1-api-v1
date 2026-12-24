<?php

declare(strict_types=1);

use App\Actions\Agents\ReceiveCustomerMessage;
use App\Actions\Artifacts\StoreArtifact;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Ai\Tools\Agents\PlaybookTool;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\UsagePeriod;
use App\Models\Channels\ChannelAccount;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall as ToolCallRecord;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Routing\SourceId;
use App\Services\Artifacts\DocumentRenderer;
use App\Services\Channels\ChannelManager;
use App\Services\Knowledge\KnowledgeBase;
use App\Services\Runtime\Loop\TurnRunner;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Transcription;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;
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

/** Give every agent one tool that acts. */
function flowActingTool(): void
{
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
}

/** Start a chat with the agent's draft. */
function flowDraftChat(object $test, array $with = []): AgentConversation
{
    return AgentConversation::query()->findOrFail($test->postJson("{$test->api}/agents/{$test->agent->id}/conversations", ['draft' => true, ...$with])->assertCreated()->json('data.conversation.id'));
}

/** Send a message in a chat. */
function flowSay(object $test, AgentConversation $chat, array $message)
{
    return $test->post("{$test->api}/agents/{$test->agent->id}/conversations/{$chat->id}/messages", $message, ['Accept' => 'application/json']);
}

/** Publish the agent and put it on the account. */
function flowDeployed(object $test): void
{
    $test->postJson("{$test->api}/agents/{$test->agent->id}/versions")->assertCreated();
    $test->postJson("{$test->api}/agents/{$test->agent->id}/deployments", ['channel_account_id' => $test->account->id])->assertCreated();
}

/** Publish a Playbook that gives back one text. */
function flowPlaybook(object $test, string $name): Workflow
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => $name, 'slug' => Str::lower(Str::random(8))]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => ' invoice 77 ']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return $workflow;
}

it('never leaves a chat stuck when someone writes while the agent works and it then asks for approval', function (bool $decides): void {
    flowActingTool();
    $chat = flowDraftChat($this);
    Queue::fake([RunTurnJob::class]);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'a']), 'Waiting for you.', 'Next.', 'Next.', 'Next.']);
    flowSay($this, $chat, ['text' => 'one'])->assertStatus(202);
    flowSay($this, $chat, ['text' => 'two'])->assertStatus(202);
    $run = fn () => Turn::query()->where('status', 'queued')->get()->each(fn (Turn $turn) => resolve(TurnRunner::class)->run($turn));
    $run();
    expect(Turn::query()->oldest('id')->pluck('status')->map->value->all())->toBe(['awaiting_approval', 'waiting']);

    if ($decides) {
        $this->postJson("{$this->api}/approvals/".Approval::query()->sole()->id.'/decision', ['decision' => 'approve'])->assertOk();
    } else {
        flowSay($this, $chat, ['text' => 'three'])->assertStatus(202);
    }

    for ($i = 0; $i < 3; $i++) {
        $run();
    }

    expect(Turn::query()->pluck('status')->map->value->unique()->all())->toBe(['completed'])
        ->and(Turn::query()->count())->toBe(3)
        ->and(FakeActionTool::$ran)->toBe($decides ? ['send_note'] : []);
})->with(['they approve' => true, 'they write again' => false]);

it('starts a waiting message that was missed', function (): void {
    $chat = flowDraftChat($this);
    Queue::fake([RunTurnJob::class]);
    $message = $chat->runtimeSession->messages()->create(['role' => 'user', 'content' => 'hello?']);
    $turn = $chat->runtimeSession->turns()->create(['user_message_id' => $message->id, 'status' => 'waiting']);
    $this->artisan('runtime:fail-stale-turns')->assertSuccessful();

    expect($turn->refresh()->status->value)->toBe('queued');
    Queue::assertPushed(RunTurnJob::class, 1);
});

it('withdraws what a stopped turn asked for, so it can\'t be approved into nothing', function (): void {
    flowActingTool();
    $chat = flowDraftChat($this);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'a']), 'Waiting for you.']);
    flowSay($this, $chat, ['text' => 'one'])->assertStatus(202);
    $this->postJson("{$this->api}/runtime/turns/".Turn::query()->sole()->id.'/cancel')->assertOk();

    $approval = Approval::query()->sole();
    expect($approval->status)->toBe(ApprovalStatus::Withdrawn);
    $this->postJson("{$this->api}/approvals/{$approval->id}/decision", ['decision' => 'approve'])->assertConflict();
    expect(FakeActionTool::$ran)->toBe([]);
});

it('tells customers it can\'t answer and switches its triggers off in the trash, and leaves nothing behind when deleted for good', function (): void {
    flowDeployed($this);
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'agent', 'target_id' => $this->agent->id, 'type' => 'schedule', 'config' => ['cron' => '0 9 * * *'], 'created_by' => $this->workspace->owner_id, 'is_active' => true]);
    $page = $this->postJson("{$this->api}/agents/{$this->agent->id}/chat-page", ['slug' => 'shop-helper'])->assertCreated()->json('data.page.deployment_id');
    RuntimeAgent::fake(['Hi!', 'I should not answer.']);
    ($this->customer)('m1', 'hi');
    Memory::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'scope' => "agent:{$this->agent->id}", 'key' => 'k', 'value' => 'v']);

    $this->deleteJson("{$this->api}/agents/{$this->agent->id}")->assertNoContent();
    ($this->customer)('m2', 'still there?');
    expect(array_column($this->driver->sent, 'text'))->toBe(['Hi!', ReceiveCustomerMessage::DEFAULT_FALLBACK])->and($trigger->refresh()->is_active)->toBeFalse()->and($page)->not->toBeNull();

    $this->deleteJson("{$this->api}/agents/{$this->agent->id}/force")->assertNoContent();
    expect([AgentConversation::query()->count(), Session::query()->count(), Message::query()->count(), Trigger::query()->count(), Memory::query()->count()])->toBe([0, 0, 0, 0, 0])
        ->and($this->account->refresh()->destination)->toBeNull()
        ->and(ChannelAccount::query()->where('kind', 'web')->where('status', 'active')->count())->toBe(0);
});

it('reads the photos, documents and voice notes customers send, and names what it can\'t read', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    flowDeployed($this);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    Transcription::fake(['Where is my parcel?']);
    RuntimeAgent::fake(['A cat.', 'On its way.', 'I could not open it.']);
    $this->driver->fileBytes = ['p' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'v' => "OggS\x00\x02".str_repeat("\x00", 22).'OpusHead', 'x' => "MZ\x90\x00binary"];
    $send = fn (string $id, array $message) => $this->postJson(route('hooks.channels', ['account' => $this->account->id, 'secret' => $this->account->webhook_secret]), ['messages' => [['id' => $id, 'from' => 'cust-1', 'chat' => 'chat-cust-1', ...$message]]], ['X-Fake-Signature' => 'ok'])->assertOk();

    $send('m1', ['text' => 'What is this?', 'files' => [['ref' => 'p', 'name' => 'cat.png']]]);
    $send('m2', ['files' => [['ref' => 'v', 'name' => 'voice.ogg', 'type' => 'audio/ogg; codecs=opus']]]);
    $send('m3', ['files' => [['ref' => 'x', 'name' => 'setup.exe'], ['ref' => 'gone', 'name' => 'lost.pdf']]]);

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "What is this?\n\n(Files attached: cat.png)" && $prompt->attachments->count() === 1);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Where is my parcel?');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === '(Files that couldn\'t be read: setup.exe, lost.pdf)');
    expect(array_column($this->driver->sent, 'text'))->toBe(['A cat.', 'On its way.', 'I could not open it.'])->and(Artifact::query()->count())->toBe(1);
});

it('takes files in the app chat from any member, and still has them for the next question', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    $theirs = resolve(StoreArtifact::class)->handle($this->workspace, 'secret.txt', 'text/plain', 'x', ArtifactOrigin::Uploaded, $this->workspace->owner);
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    Passport::actingAs($member);
    RuntimeAgent::fake(['Two pages.', 'Page 2 is the price list.']);
    $sheet = UploadedFile::fake()->createWithContent('prices.xlsx', resolve(DocumentRenderer::class)->render('xlsx', '[["Item","Price"],["Hat",5]]'));
    $id = $this->post("{$this->api}/agents/{$this->agent->id}/conversations", ['files' => [UploadedFile::fake()->createWithContent('notes.txt', 'Page one'), $sheet]], ['Accept' => 'application/json'])->assertCreated()->json('data.conversation.id');
    $chat = AgentConversation::query()->findOrFail($id);

    flowSay($this, $chat, ['text' => 'Open it', 'attachments' => [$theirs->id]])->assertUnprocessable();
    flowSay($this, $chat, ['text' => 'And page 2?'])->assertStatus(202);

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === '(Files attached: notes.txt, prices.xlsx)' && $prompt->attachments->count() === 2);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'And page 2?' && count(collect($prompt->agent->messages())->first()->attachments) === 2);
});

it('lets members send files to Orb too', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    Passport::actingAs($member);
    RuntimeAgent::fake(['Got it.']);
    $this->post("{$this->api}/orb/messages", ['files' => [UploadedFile::fake()->createWithContent('plan.txt', 'The plan')]], ['Accept' => 'application/json'])->assertCreated();
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1);
});

it('shows the latest messages of a long chat, with the earlier ones a page back', function (): void {
    $chat = flowDraftChat($this);
    $start = now()->subDay();
    $chat->runtimeSession->messages()->createMany(array_map(fn (int $i): array => ['role' => $i % 2 ? 'user' : 'assistant', 'content' => "m{$i}"], range(1, 205)));
    Message::query()->get()->each(fn (Message $message) => $message->forceFill(['created_at' => $start->addSeconds((int) substr($message->content, 1))])->saveQuietly());

    $url = "{$this->api}/runtime/sessions/{$chat->runtime_session_id}";
    $latest = $this->getJson($url)->assertOk()->assertJsonPath('data.has_earlier_messages', true)->assertJsonCount(200, 'data.session.messages')->json('data.session.messages');
    expect($latest[0]['content'])->toBe('m6')->and($latest[199]['content'])->toBe('m205');
    $this->getJson("{$url}?before={$latest[0]['id']}")->assertOk()->assertJsonPath('data.has_earlier_messages', false)->assertJsonCount(5, 'data.session.messages')->assertJsonPath('data.session.messages.4.content', 'm5');
});

it('gives the agent a Playbook\'s result, and tells apart Playbooks whose names clash', function (): void {
    $playbooks = [flowPlaybook($this, 'Make invoice'), flowPlaybook($this, 'Make  Invoice!'), flowPlaybook($this, '请求')];
    foreach ($playbooks as $workflow) {
        $this->postJson("{$this->api}/agents/{$this->agent->id}/tools", ['kind' => 'playbook', 'ref' => $workflow->id, 'rule' => ['mode' => 'allow']])->assertCreated();
    }
    $names = PlaybookTool::names($this->workspace->id, array_map(fn (Workflow $workflow): string => $workflow->id, $playbooks));
    expect(array_unique($names))->toHaveCount(3)->and($names[$playbooks[0]->id])->toBe('playbook_make_invoice');

    RuntimeAgent::fake([new ToolCall('p1', $names[$playbooks[2]->id], []), 'Invoice 77 is made.']);
    flowDraftChat($this, ['text' => 'Make it']);
    expect(ToolCallRecord::query()->where('tool_call_id', 'p1')->sole()->result)->toContain('Status: completed')->toContain('invoice 77');
});

it('replaces a message with its edit, dropping what followed but keeping the record', function (): void {
    RuntimeAgent::fake(['Paris.', 'Also Paris.', 'Rome.']);
    $chat = flowDraftChat($this, ['text' => 'Capital of France?']);
    flowSay($this, $chat, ['text' => 'Sure?'])->assertStatus(202);
    $first = Message::query()->where('content', 'Capital of France?')->sole();
    flowSay($this, $chat, ['text' => 'Capital of Italy?', 'replaces_message_id' => $first->id])->assertStatus(202);

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Capital of Italy?' && collect($prompt->agent->messages())->isEmpty());
    $this->getJson("{$this->api}/runtime/sessions/{$chat->runtime_session_id}")->assertJsonCount(2, 'data.session.messages')->assertJsonPath('data.session.messages.1.content', 'Rome.');
    expect(Message::query()->count())->toBe(6)->and(Turn::query()->count())->toBe(3);
    flowSay($this, $chat, ['text' => 'Again', 'replaces_message_id' => $first->id])->assertConflict();
});

it('follows the skill picked for a message, always knows what it is set to know, and recalls the person\'s other chats', function (): void {
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.default_for_embeddings', 'openai');
    Embeddings::fake();
    resolve(KnowledgeBase::class)->ingest($this->workspace, 'Returns are free for 30 days.', 'returns.md', 'policy');
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Pirate', 'slug' => 'pirate', 'instructions' => 'Talk like a pirate.']);
    $other = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Other', 'slug' => 'other', 'instructions' => 'No.']);
    $tools = "{$this->api}/agents/{$this->agent->id}/tools";
    $this->postJson($tools, ['kind' => 'skill', 'ref' => $skill->id])->assertCreated();
    $this->postJson($tools, ['kind' => 'knowledge', 'ref' => 'policy', 'config' => ['mode' => 'sometimes']])->assertUnprocessable();
    $this->postJson($tools, ['kind' => 'knowledge', 'ref' => 'policy', 'config' => ['mode' => 'always']])->assertCreated();
    RuntimeAgent::fake(['Noted.', 'Arr.', 'Plain.']);
    flowDraftChat($this, ['text' => 'My order is A-17']);
    $chat = flowDraftChat($this);

    flowSay($this, $chat, ['text' => 'Hi', 'skill_id' => $other->id])->assertUnprocessable();
    flowSay($this, $chat, ['text' => 'Ahoy', 'skill_id' => $skill->id])->assertStatus(202);
    flowSay($this, $chat, ['text' => 'Normal again'])->assertStatus(202);

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Ahoy' && str_contains($prompt->agent->instructions(), 'Talk like a pirate.') && str_contains($prompt->agent->instructions(), 'Returns are free for 30 days.') && str_contains($prompt->agent->instructions(), 'they said: "My order is A-17"'));
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Normal again' && ! str_contains($prompt->agent->instructions(), 'Talk like a pirate.'));
});

it('runs at the agent\'s own limits and where it asked its model to run', function (): void {
    $model = ModelCatalog::query()->create(['slug' => 'big', 'display_name' => 'Big', 'brand' => 'x']);
    $first = $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'big-a', 'priority' => 0, 'is_enabled' => true]);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    $second = $model->routes()->create(['execution_provider' => 'openai', 'execution_model_id' => 'big-o', 'member_label' => 'Second', 'priority' => 1, 'is_enabled' => true]);
    $url = "{$this->api}/agents/{$this->agent->id}";

    $this->patchJson($url, ['model_source' => ['source' => SourceId::forRoute($second->id)]])->assertUnprocessable();
    $this->patchJson($url, ['settings' => ['max_steps' => 1000]])->assertUnprocessable();
    $this->patchJson($url, ['model_catalog_id' => $model->id, 'model_source' => ['source' => SourceId::forRoute($second->id), 'strict' => true], 'settings' => ['max_tokens' => 900, 'max_steps' => 7, 'top_p' => 0.4]])->assertOk()->assertJsonPath('data.agent.model_source.strict', true);
    RuntimeAgent::fake(['ok']);
    flowDraftChat($this, ['text' => 'x']);

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->model === 'big-o' && $prompt->agent->maxTokens() === 900 && $prompt->agent->maxSteps() === 7 && $prompt->agent->topP() === 0.4);
    expect($first->is_enabled)->toBeTrue();
});

it('warns when an app step runs on someone\'s own account, or on none that customers could use', function (): void {
    syncSetup('connectors');
    $gmail = Connector::query()->where('key', 'gmail')->sole()->id;
    $own = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $gmail, 'created_by' => $this->workspace->owner_id, 'scope' => ConnectorCredentialScope::Personal, 'name' => 'Mine', 'data' => ['access_token' => 'x']]);
    $tool = $this->postJson("{$this->api}/agents/{$this->agent->id}/tools", ['kind' => 'node', 'ref' => 'gmail_get_profile', 'config' => ['credential_id' => $own->id]])->assertCreated()->json('data.tool.id');

    expect($this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated()->json('data.warnings.0.message'))->toContain($this->workspace->owner->name.'\'s personal account');
    $this->patchJson("{$this->api}/agents/{$this->agent->id}/tools/{$tool}", ['config' => null])->assertOk();
    expect($this->postJson("{$this->api}/agents/{$this->agent->id}/deployments", ['channel_account_id' => $this->account->id])->assertCreated()->json('data.warnings.0.message'))->toContain('no team account');

    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $gmail, 'scope' => ConnectorCredentialScope::Team, 'name' => 'Team', 'data' => ['access_token' => 'y']]);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated()->assertJsonPath('data.warnings', []);
});

it('keeps the original messages current when an edit is refused for credits', function (): void {
    RuntimeAgent::fake(['Paris.']);
    $chat = flowDraftChat($this, ['text' => 'Capital of France?']);
    $first = Message::query()->where('content', 'Capital of France?')->sole();
    UsagePeriod::query()->update(['credits_limit' => 0]);
    CreditGrant::query()->delete();

    flowSay($this, $chat, ['text' => 'Capital of Italy?', 'replaces_message_id' => $first->id])->assertStatus(402);

    $this->getJson("{$this->api}/runtime/sessions/{$chat->runtime_session_id}")->assertJsonCount(2, 'data.session.messages')->assertJsonPath('data.session.messages.0.content', 'Capital of France?');
    expect(Turn::query()->count())->toBe(1);
});
