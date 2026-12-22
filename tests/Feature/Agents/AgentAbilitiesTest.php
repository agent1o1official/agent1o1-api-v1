<?php

declare(strict_types=1);

use App\Actions\Agents\StartAgentConversation;
use App\Ai\Agents\Agents\AgentDraftAgent;
use App\Ai\Agents\Agents\ConversationScorerAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\ConversationSource;
use App\Enums\Integrations\ActionEffect;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentScore;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Runtime\Message;
use App\Models\Runtime\ToolCall as ToolCallRecord;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Notifications\Agents\AgentChatNeedsAttention;
use App\Notifications\Agents\AgentReport;
use App\Services\Agents\AgentToolbox;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Knowledge\KnowledgeBase;
use App\Services\Runtime\Context\KnowledgeCitations;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note'), new FakeActionTool('wipe_records', ActionEffect::Destructive)];
        }
    });
    $this->workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Make an agent that acts alone. */
function ableAgent(object $test, array $settings = [], array $attributes = []): Agent
{
    return Agent::query()->findOrFail($test->postJson("{$test->api}/agents", ['name' => 'Helper', 'instructions' => 'Help.', 'autonomy' => 'autopilot', 'settings' => $settings, ...$attributes])->assertCreated()->json('data.agent.id'));
}

/** Talk to its draft. */
function talk(object $test, Agent $agent, string $text = 'Go'): array
{
    return $test->postJson("{$test->api}/agents/{$agent->id}/conversations", ['draft' => true, 'text' => $text])->assertCreated()->json('data.conversation');
}

it('makes files, as new versions of the same name in one conversation', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    RuntimeAgent::fake([
        new ToolCall('f1', 'create_file', ['filename' => 'report.pdf', 'content' => '# Report']),
        new ToolCall('f2', 'create_file', ['filename' => 'report.pdf', 'content' => '# Better report']),
        new ToolCall('f3', 'create_file', ['filename' => 'leads.xlsx', 'content' => '[{"name":"Ana"}]']),
        new ToolCall('f4', 'create_file', ['filename' => 'run.exe', 'content' => 'x']),
        'Done.',
    ]);
    talk($this, ableAgent($this));

    expect(Artifact::query()->orderBy('filename')->orderBy('version')->get()->map(fn (Artifact $file): string => "{$file->filename} v{$file->version}")->all())->toBe(['leads.xlsx v1', 'report.pdf v1', 'report.pdf v2'])
        ->and(Artifact::query()->distinct()->count('group_id'))->toBe(2)
        ->and(Storage::disk(config()->string('artifacts.disk'))->get(Artifact::query()->where('version', 2)->sole()->path))->toStartWith('%PDF')
        ->and(ToolCallRecord::query()->where('tool_call_id', 'f4')->value('result'))->toContain('End the filename in one of');
});

it('searches the text files it made, only their newest version, and keeps numbering a deleted file it makes again', function (): void {
    config()->set('ai.providers.openai.key', 'platform-key');
    Storage::fake(config()->string('artifacts.disk'));
    Embeddings::fake();
    RuntimeAgent::fake([
        new ToolCall('f1', 'create_file', ['filename' => 'plan.md', 'content' => 'Launch on Monday.']),
        new ToolCall('f2', 'create_file', ['filename' => 'plan.md', 'content' => 'Launch on Friday.']),
        'Done.',
    ]);
    $agent = ableAgent($this);
    $conversation = talk($this, $agent);

    $chunks = DocumentEmbedding::query()->where('collection', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.$agent->id)->pluck('chunk_text')->all();
    expect($chunks)->toBe(['Launch on Friday.']);

    $tools = collect(resolve(AgentToolbox::class)->tools(Turn::query()->where('session_id', $conversation['runtime_session_id'])->firstOrFail(), resolve(AgentSnapshots::class)->fromDraft($agent), AgentAutonomy::Autopilot))->map->name()->all();
    expect($tools)->toContain('search_knowledge');

    Artifact::query()->get()->each->delete();
    RuntimeAgent::fake([new ToolCall('f3', 'create_file', ['filename' => 'plan.md', 'content' => 'Launch next week.']), 'Done.']);
    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}/messages", ['text' => 'Again'])->assertSuccessful();

    expect(Artifact::query()->orderBy('version')->pluck('version')->all())->toBe([1, 2, 3]);
});

it('comes back to the conversation when a follow-up is due, and can cancel one', function (): void {
    RuntimeAgent::fake([new ToolCall('s1', 'schedule_follow_up', ['title' => 'Check', 'task' => 'Check the PR', 'run_at' => now()->addHours(2)->format('Y-m-d H:i')]), 'Will do.', 'The PR is merged.', new ToolCall('s2', 'schedule_follow_up', ['title' => 'Daily', 'task' => 'Report', 'cron' => '0 9 * * *']), 'Every day.']);
    $agent = ableAgent($this);
    $conversation = talk($this, $agent);
    $trigger = Trigger::query()->sole();
    expect($trigger->created_by)->toBe($this->workspace->owner_id);

    $this->travel(125)->minutes();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect(Message::query()->where('session_id', $conversation['runtime_session_id'])->where('role', 'assistant')->latest('id')->value('content'))->toBe('The PR is merged.')
        ->and($trigger->refresh()->is_active)->toBeFalse();

    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}/messages", ['text' => 'Every day please'])->assertStatus(202);
    $daily = Trigger::query()->where('is_active', true)->sole();
    RuntimeAgent::fake([new ToolCall('s3', 'list_follow_ups', []), new ToolCall('s4', 'cancel_follow_up', ['id' => $daily->id]), 'Cancelled.']);
    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}/messages", ['text' => 'Stop it'])->assertStatus(202);
    expect($daily->refresh()->is_active)->toBeFalse()
        ->and(ToolCallRecord::query()->where('tool_call_id', 's3')->value('result'))->toContain('Daily: Report');
});

it('refuses a follow-up too far ahead or one that repeats too often', function (): void {
    RuntimeAgent::fake([
        new ToolCall('f1', 'schedule_follow_up', ['title' => 'Later', 'task' => 'Check in', 'run_at' => now()->addDays(400)->format('Y-m-d H:i')]),
        new ToolCall('f2', 'schedule_follow_up', ['title' => 'Often', 'task' => 'Poll', 'cron' => '*/5 * * * *']),
        'I could not set either.',
    ]);
    talk($this, ableAgent($this));

    expect(Trigger::query()->count())->toBe(0)
        ->and(ToolCallRecord::query()->where('tool_call_id', 'f1')->value('result'))->toContain('at most 365 days away')
        ->and(ToolCallRecord::query()->where('tool_call_id', 'f2')->value('result'))->toContain('at most once every 60 minutes');
});

it('refuses a follow-up set by hand through the trigger API', function (): void {
    $agent = ableAgent($this);
    $this->postJson("{$this->api}/triggers", ['target_type' => 'agent', 'target_id' => $agent->id, 'type' => 'schedule', 'config' => ['cron' => '0 9 * * *', 'follow_up' => ['conversation_id' => 'x']]])->assertJsonValidationErrors('config.follow_up');
});

it('finds what was said in the person\'s earlier chats with it, and nobody else\'s', function (): void {
    $agent = ableAgent($this);
    RuntimeAgent::fake(['Noted: the launch is in May.', new ToolCall('h1', 'search_past_chats', ['query' => 'launch']), 'May.']);
    talk($this, $agent, 'The launch is in May');
    talk($this, $agent, 'When was the launch again?');

    expect(ToolCallRecord::query()->sole()->getAttribute('result'))->toContain('The launch is in May')->not->toContain('again?');
});

it('reads a whole earlier chat of the person\'s by its id, and nobody else\'s', function (): void {
    $agent = ableAgent($this);
    RuntimeAgent::fake(['Noted: the launch is in May.']);
    $earlier = talk($this, $agent, 'The launch is in May, venue is Pune');
    $stranger = AgentConversation::query()->create(['workspace_id' => $this->workspace->id, 'agent_id' => $agent->id, 'user_id' => User::factory()->create()->id, 'source' => ConversationSource::Test, 'title' => 'Theirs']);

    RuntimeAgent::fake([new ToolCall('r1', 'read_past_chat', ['chat_id' => $earlier['id']]), new ToolCall('r2', 'read_past_chat', ['chat_id' => $stranger->id]), 'Pune.']);
    talk($this, $agent, 'Where was the launch?');

    $results = ToolCallRecord::query()->oldest()->oldest('id')->get()->map(fn (ToolCallRecord $record): string => (string) $record->getAttribute('result'));
    expect($results[0])->toContain('venue is Pune')->toContain('Noted: the launch is in May.')
        ->and($results[1])->toBe('No earlier chat of yours with this person has that id.');
});

it('changes its own draft and skills only when allowed', function (): void {
    $calls = [new ToolCall('e1', 'update_instructions', ['instructions' => 'Be brief.', 'reason' => 'Asked']), new ToolCall('e2', 'create_skill', ['name' => 'Refunds', 'description' => 'Handle refunds', 'instructions' => 'Check the date.']), 'Saved.'];
    RuntimeAgent::fake($calls);
    $agent = ableAgent($this, ['edit_instructions' => true, 'edit_skills' => true]);
    talk($this, $agent);

    expect($agent->refresh()->instructions)->toBe('Be brief.')
        ->and($agent->tools()->sole()->ref)->toBe(Skill::query()->sole()->id);

    RuntimeAgent::fake([new ToolCall('e3', 'update_skill', ['slug' => Skill::query()->sole()->slug, 'instructions' => 'Check the date twice.', 'reason' => 'Better']), 'Saved.']);
    talk($this, $agent);
    expect(Skill::query()->sole()->instructions)->toBe('Check the date twice.');

    $this->patchJson("{$this->api}/agents/{$agent->id}", ['settings' => ['edit_skills' => false]])->assertOk()->assertJsonPath('data.agent.settings.edit_instructions', true);
    $this->patchJson("{$this->api}/agents/{$agent->id}", ['settings' => ['fly' => true]])->assertUnprocessable();
});

it('keeps the skill tools from a person who cannot manage skills', function (): void {
    RuntimeAgent::fake(['Hello.']);
    $agent = ableAgent($this, ['edit_skills' => true, 'edit_instructions' => true]);
    $conversation = talk($this, $agent);
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member']);
    AgentConversation::query()->findOrFail($conversation['id'])->update(['user_id' => $member->id]);

    $tools = collect(resolve(AgentToolbox::class)->tools(Turn::query()->where('session_id', $conversation['runtime_session_id'])->firstOrFail(), resolve(AgentSnapshots::class)->fromDraft($agent), AgentAutonomy::Autopilot))->map->name()->all();

    expect($tools)->not->toContain('create_skill')->not->toContain('import_skills')->not->toContain('update_instructions');
});

it('searches the web when every provider can, at the agent\'s own temperature', function (): void {
    RuntimeAgent::fake(['ok', 'ok']);
    $web = fn (AgentPrompt $prompt): array => array_values(array_filter([...$prompt->agent->tools()], fn (object $tool): bool => $tool instanceof ProviderTool));

    talk($this, ableAgent($this, ['temperature' => 0.2]));
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->temperature() === 0.2 && $web($prompt) !== [] && $web($prompt)[0] instanceof WebSearch && count($web($prompt)) === 1);

    talk($this, ableAgent($this, ['web_search' => false]), 'No web');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'No web' && $web($prompt) === []);
});

it('numbers the sources a reply cites and drops ones it made up', function (): void {
    foreach (['openai', 'gemini'] as $provider) {
        config()->set("ai.providers.{$provider}.key", 'platform-key');
    }

    Embeddings::fake();
    $chunk = resolve(KnowledgeBase::class)->ingest($this->workspace, 'Refunds take 5 days.', 'refunds.md', 'faq', ['url' => 'https://example.com/refunds'])->sole();
    $entry = KnowledgeCitations::entry('K', $chunk->id, 'refunds.md', null, '');
    $ref = substr($entry, 1, 7);
    RuntimeAgent::fake([new ToolCall('k1', 'search_knowledge', ['query' => 'refunds']), "Five days [{$ref}]. Or never [KFFFFFF]. Yes, five [{$ref}]."]);
    $agent = ableAgent($this);
    $this->postJson("{$this->api}/agents/{$agent->id}/tools", ['kind' => 'knowledge', 'ref' => 'faq'])->assertCreated();

    $conversation = talk($this, $agent);

    $this->getJson("{$this->api}/runtime/sessions/{$conversation['runtime_session_id']}")->assertOk()
        ->assertJsonPath('data.session.messages.1.content', 'Five days [1]. Or never. Yes, five [1].')
        ->assertJsonPath('data.session.messages.1.citations', [['number' => 1, 'ref' => $ref, 'source' => 'refunds.md', 'url' => 'https://example.com/refunds', 'snippet' => 'Refunds take 5 days.']]);
});

it('scores quiet conversations, and alerts on a failed criterion that should', function (): void {
    Notification::fake();
    $agent = ableAgent($this);
    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['enabled' => true, 'criteria' => [['key' => 'polite', 'name' => 'Polite', 'description' => 'Stays polite', 'alert' => true]], 'tags' => [['name' => 'refund', 'description' => 'About a refund']], 'data_points' => [['key' => 'order', 'name' => 'Order', 'description' => 'Order number']]])
        ->assertOk()->assertJsonPath('data.settings.criteria.0.alert', true);
    ConversationScorerAgent::fake([
        ['criteria' => [['key' => 'polite', 'result' => 'failure', 'reason' => 'Rude'], ['key' => 'made_up', 'result' => 'failure', 'reason' => '']], 'tags' => ['refund', 'other'], 'data' => [['key' => 'order', 'value' => 'A1'], ['key' => 'x', 'value' => 'y']], 'sentiment' => 'negative', 'outcome' => 'failure', 'summary' => 'It was rude.'],
        ['criteria' => [['key' => 'polite', 'result' => 'success', 'reason' => 'Fine']], 'tags' => [], 'data' => [], 'sentiment' => 'neutral', 'outcome' => 'success', 'summary' => 'Fine.'],
    ]);
    RuntimeAgent::fake(['No.']);

    $conversation = talk($this, $agent, 'Refund A1');

    $score = AgentScore::query()->sole();
    expect($score->criteria)->toHaveCount(1)->and($score->tags)->toBe(['refund'])->and($score->data)->toBe(['order' => 'A1']);
    $this->getJson("{$this->api}/agents/{$agent->id}/scores?grade=needs_attention")->assertOk()->assertJsonCount(1, 'data');
    Notification::assertSentToTimes($this->workspace->owner, AgentChatNeedsAttention::class, 1);

    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}/score")->assertOk()->assertJsonPath('data.score.grade', 'pass');
    expect(AgentScore::query()->count())->toBe(1);
});

it('grades with the model the settings pick, reading data points as their type', function (): void {
    $agent = ableAgent($this);
    $grader = ModelCatalog::query()->create(['slug' => 'grader', 'display_name' => 'Grader', 'brand' => 'anthropic', 'is_active' => true]);
    $grader->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-grader', 'priority' => 0, 'is_enabled' => true]);
    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['model_catalog_id' => (string) Str::uuid()])->assertJsonValidationErrors('model_catalog_id');
    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['data_points' => [['key' => 'x', 'name' => 'X', 'description' => 'X', 'data_type' => 'date']]])->assertJsonValidationErrors('data_points.0.data_type');
    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['enabled' => true, 'model_catalog_id' => $grader->id, 'data_points' => [
        ['key' => 'items', 'name' => 'Items', 'description' => 'How many items', 'data_type' => 'integer'],
        ['key' => 'refund', 'name' => 'Refund', 'description' => 'Asked for a refund', 'data_type' => 'boolean'],
        ['key' => 'order', 'name' => 'Order', 'description' => 'Order number'],
    ]])->assertOk()->assertJsonPath('data.settings.model_catalog_id', $grader->id)->assertJsonPath('data.settings.data_points.2.data_type', 'string');
    ConversationScorerAgent::fake([
        ['criteria' => [], 'tags' => [], 'data' => [['key' => 'items', 'value' => '3'], ['key' => 'refund', 'value' => 'yes'], ['key' => 'order', 'value' => 'A1']], 'sentiment' => 'neutral', 'outcome' => 'success', 'summary' => 'Fine.'],
    ]);
    RuntimeAgent::fake(['Sure.']);

    talk($this, $agent, 'Refund 3 items on A1');

    expect(AgentScore::query()->sole()->data)->toBe(['items' => 3, 'refund' => true, 'order' => 'A1']);
    expect(AiCallEvent::query()->where('feature', 'agent_scoring')->sole()->model)->toBe('claude-grader');
});

it('scores sentiment with the agent\'s guidance, or not at all when it is switched off', function (): void {
    $agent = ableAgent($this);
    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['enabled' => true, 'sentiment_guidance' => 'Short answers are not rude.'])
        ->assertOk()->assertJsonPath('data.settings.sentiment_enabled', true)->assertJsonPath('data.settings.sentiment_guidance', 'Short answers are not rude.');
    ConversationScorerAgent::fake([
        ['criteria' => [], 'tags' => [], 'data' => [], 'sentiment' => 'negative', 'outcome' => 'success', 'summary' => 'Fine.'],
        ['criteria' => [], 'tags' => [], 'data' => [], 'sentiment' => 'negative', 'outcome' => 'success', 'summary' => 'Fine.'],
    ]);
    RuntimeAgent::fake(['Yes.']);

    $conversation = talk($this, $agent, 'Hi');
    expect(AgentScore::query()->sole()->getAttribute('sentiment'))->toBe('negative');
    ConversationScorerAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Short answers are not rude.'));

    $this->patchJson("{$this->api}/agents/{$agent->id}/scoring-settings", ['sentiment_enabled' => false])->assertOk();
    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}/score")->assertOk()->assertJsonPath('data.score.sentiment', null);
});

it('emails a triggered agent\'s report to the members its trigger names', function (): void {
    Notification::fake();
    $stranger = Workspace::factory()->create()->owner;
    $agent = ableAgent($this);
    $this->postJson("{$this->api}/agents/{$agent->id}/versions")->assertCreated();
    $trigger = $this->postJson("{$this->api}/triggers", ['target_type' => 'agent', 'target_id' => $agent->id, 'type' => 'schedule', 'config' => ['cron' => '0 9 * * *', 'email_report' => ['recipients' => [$this->workspace->owner_id, $stranger->id], 'subject' => 'Sales', 'attach_pdf' => true]]])->assertCreated()->json('data.trigger.id');
    RuntimeAgent::fake(["# Sales\n\n- Up **10%**"]);

    $this->postJson("{$this->api}/triggers/{$trigger}/run")->assertSuccessful();

    Notification::assertNotSentTo($stranger, AgentReport::class);
    Notification::assertSentTo($this->workspace->owner, AgentReport::class, function (AgentReport $report): bool {
        $mail = $report->toMail($this->workspace->owner);

        return $mail->subject === 'Sales' && str_contains((string) $mail->render(), '10%</strong>') && count($mail->rawAttachments) === 1;
    });
});

it('cuts a very long report in its email and points to the rest', function (): void {
    $conversation = resolve(StartAgentConversation::class)->handle(ableAgent($this), $this->workspace->owner, ConversationSource::Test, onDraft: true);
    $long = str_repeat('a', AgentReport::MAX_EMAIL_CHARACTERS).'TAIL';

    $cut = (string) new AgentReport($conversation, $long, 'turn-1', 'Sales', false)->toMail($this->workspace->owner)->render();
    $short = (string) new AgentReport($conversation, 'All good.', 'turn-2', 'Sales', false)->toMail($this->workspace->owner)->render();

    expect($cut)->not->toContain('TAIL')->toContain('The report continues in the app.')
        ->and($short)->toContain('All good.')->not->toContain('The report continues');
});

it('drafts an agent from a description, and tags, teaches, renames and deletes for good', function (): void {
    AgentDraftAgent::fake([['name' => 'Triage', 'description' => 'Sorts tickets', 'instructions' => 'You sort tickets.', 'icon' => 'nope', 'color' => 'blue']]);
    $this->postJson("{$this->api}/agents/draft", ['description' => 'Sort support tickets'])->assertOk()->assertJsonPath('data.draft.name', 'Triage')->assertJsonPath('data.draft.icon', 'bot')->assertJsonPath('data.draft.color', 'blue');

    $agent = ableAgent($this);
    $tag = $this->postJson("{$this->api}/tags", ['name' => 'Support', 'color' => '#10A37F'])->assertCreated()->json('data.tag.id');
    $this->putJson("{$this->api}/agents/{$agent->id}/tags", ['tag_ids' => [$tag]])->assertOk()->assertJsonPath('data.agent.tags.0.name', 'Support');
    ableAgent($this);
    $this->getJson("{$this->api}/agents?tag_id={$tag}")->assertJsonCount(1, 'data');

    $this->postJson("{$this->api}/agents/{$agent->id}/memories", ['key' => 'tone', 'value' => 'Friendly'])->assertCreated();
    $this->getJson("{$this->api}/agents/{$agent->id}/memories")->assertJsonPath('data.memories.0.value', 'Friendly');

    RuntimeAgent::fake(['Hi']);
    $conversation = talk($this, $agent);
    $this->patchJson("{$this->api}/agents/{$agent->id}/conversations/{$conversation['id']}", ['title' => 'Hello'])->assertOk()->assertJsonPath('data.conversation.title', 'Hello');

    $this->deleteJson("{$this->api}/agents/{$agent->id}/force")->assertNotFound();
    $this->deleteJson("{$this->api}/agents/{$agent->id}")->assertNoContent();
    $this->deleteJson("{$this->api}/agents/{$agent->id}/force")->assertNoContent();
    expect(Agent::withTrashed()->find($agent->id))->toBeNull();
});
