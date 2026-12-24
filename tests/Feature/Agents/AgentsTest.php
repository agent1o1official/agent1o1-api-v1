<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Agents\AgentInstructionsAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Data\Triggers\IncomingEvent;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\ConversationSource;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\Run;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentHost;
use App\Services\Runtime\Tools\ToolRegistry;
use App\Services\Triggers\TriggerIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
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
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/agents";
    Passport::actingAs($this->workspace->owner);
});

/** Make an agent through the API. */
function makeAgent(object $test, array $attributes = []): Agent
{
    return Agent::query()->findOrFail($test->postJson($test->base, ['name' => 'Support Bot', 'instructions' => 'Answer support questions.', ...$attributes])->assertCreated()->json('data.agent.id'));
}

it('makes, changes, copies, trashes and restores agents, with slugs that stay unique', function (): void {
    $agent = makeAgent($this, ['description' => 'Helps customers']);
    $second = makeAgent($this);
    expect($agent->slug)->toBe('support-bot')->and($second->slug)->toBe('support-bot-2');
    expect(makeAgent($this, ['slug' => 'helpdesk'])->slug)->toBe('helpdesk');
    $this->postJson($this->base, ['name' => 'Taken', 'slug' => 'helpdesk'])->assertJsonValidationErrors('slug');
    $this->postJson($this->base, ['name' => 'Odd', 'slug' => 'Not A Slug'])->assertJsonValidationErrors('slug');
    $this->patchJson("{$this->base}/{$agent->id}", ['slug' => 'renamed'])->assertJsonValidationErrors('slug');

    $this->patchJson("{$this->base}/{$agent->id}", ['autonomy' => 'autopilot', 'instructions' => 'Be kind.'])->assertOk()->assertJsonPath('data.agent.autonomy', 'autopilot');
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'knowledge', 'ref' => 'faq'])->assertCreated();

    $copy = $this->postJson("{$this->base}/{$agent->id}/duplicate")->assertCreated()->assertJsonPath('data.agent.name', 'Support Bot (copy)')->assertJsonPath('data.agent.tools.0.ref', 'faq');
    expect($copy->json('data.agent.slug'))->toBe('support-bot-copy');
    $this->patchJson("{$this->base}/{$agent->id}", ['test_mode' => true])->assertOk();
    $this->postJson("{$this->base}/{$agent->id}/duplicate", ['name' => 'Night Shift'])->assertCreated()->assertJsonPath('data.agent.name', 'Night Shift')->assertJsonPath('data.agent.test_mode', true);

    $this->deleteJson("{$this->base}/{$agent->id}")->assertNoContent();
    $this->getJson("{$this->base}?trashed=1")->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("{$this->base}/{$agent->id}/restore")->assertOk();
    $this->getJson($this->base)->assertJsonCount(5, 'data');

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->getJson("{$this->base}/{$agent->id}")->assertOk();
    $this->patchJson("{$this->base}/{$agent->id}", ['name' => 'Mine'])->assertForbidden();
});

it('keeps agents within the plan when making, copying and restoring them', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['agents' => 2]]);
    $agent = makeAgent($this);
    makeAgent($this);

    $this->postJson($this->base, ['name' => 'One too many'])->assertStatus(402);
    $this->postJson("{$this->base}/{$agent->id}/duplicate")->assertStatus(402);

    $this->deleteJson("{$this->base}/{$agent->id}")->assertNoContent();
    makeAgent($this, ['name' => 'Takes the slot']);
    $this->postJson("{$this->base}/{$agent->id}/restore")->assertStatus(402);
});

it('only adds tools that exist in the workspace, and app steps only on the team\'s or the editor\'s own account', function (): void {
    syncSetup('connectors');
    $agent = makeAgent($this);
    $teammate = User::factory()->create();
    $theirs = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'gmail')->sole()->id, 'created_by' => $teammate->id, 'scope' => ConnectorCredentialScope::Personal, 'name' => 'Theirs', 'data' => ['access_token' => 'x']]);
    $team = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'gmail')->sole()->id, 'scope' => ConnectorCredentialScope::Team, 'name' => 'Team', 'data' => ['access_token' => 'y']]);
    $elsewhere = Workflow::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Other', 'slug' => 'other']);

    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'no_such_step'])->assertUnprocessable();
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'playbook', 'ref' => $elsewhere->id])->assertUnprocessable();
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'subagent', 'ref' => $agent->id])->assertUnprocessable();
    $private = Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $teammate->id, 'name' => 'Private', 'slug' => 'private', 'instructions' => 'Mine.', 'is_shared' => false]);
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'skill', 'ref' => $private->id])->assertUnprocessable();
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'gmail_send_email', 'config' => ['credential_id' => $theirs->id]])->assertUnprocessable()->assertJsonValidationErrors('config.credential_id');
    $tool = $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'gmail_send_email', 'config' => ['credential_id' => $team->id], 'exposed_fields' => ['to', 'subject', 'body']])->assertCreated()->json('data.tool.id');
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'gmail_send_email'])->assertUnprocessable();

    $this->patchJson("{$this->base}/{$agent->id}/tools/{$tool}", ['exposed_fields' => ['to']])->assertOk()->assertJsonPath('data.tool.exposed_fields', ['to']);
    $this->deleteJson("{$this->base}/{$agent->id}/tools/{$tool}")->assertNoContent();
});

it('runs conversations on the version they started with, tests the draft, and restores an old version into the draft', function (): void {
    $agent = makeAgent($this, ['instructions' => 'Version one rules.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'hi'])->assertStatus(409);

    $this->postJson("{$this->base}/{$agent->id}/versions", ['note' => 'First'])->assertCreated()->assertJsonPath('data.version.version', 1);
    $this->patchJson("{$this->base}/{$agent->id}", ['instructions' => 'Draft rules.'])->assertOk();

    RuntimeAgent::fake(['From version one.', 'From the draft.']);
    $live = $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'hi'])->assertCreated()->assertJsonPath('data.conversation.version', 1)->json('data.conversation');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'Version one rules.'));
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'hi', 'draft' => true])->assertCreated()->assertJsonPath('data.conversation.version', null);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'Draft rules.'));

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/runtime/sessions/{$live['runtime_session_id']}")->assertOk()->assertJsonPath('data.session.messages.1.content', 'From version one.');
    $this->getJson("{$this->base}/{$agent->id}/versions/1")->assertOk()->assertJsonPath('data.version.snapshot.instructions', 'Version one rules.');

    $this->postJson("{$this->base}/{$agent->id}/versions/1/restore")->assertOk()->assertJsonPath('data.agent.instructions', 'Version one rules.')->assertJsonPath('data.agent.published_version', 1);
});

it('lets autonomy decide what waits: ask holds changes, autopilot acts but holds the irreversible, read-only refuses changes', function (): void {
    $agent = makeAgent($this);

    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting for approval.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Email Sam', 'draft' => true])->assertCreated();
    expect(FakeActionTool::$ran)->toBe([])->and(Approval::query()->sole()->source->value)->toBe('agent_action');

    $agent->update(['autonomy' => 'autopilot']);
    RuntimeAgent::fake([new ToolCall('c2', 'send_note', ['to' => 'sam@acme.com']), new ToolCall('c3', 'wipe_records', []), 'Sent; the wipe waits.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Email Sam and wipe', 'draft' => true])->assertCreated();
    expect(FakeActionTool::$ran)->toBe(['send_note'])->and(Approval::query()->count())->toBe(2);

    $agent->update(['autonomy' => 'read_only']);
    RuntimeAgent::fake([new ToolCall('c4', 'send_note', ['to' => 'sam@acme.com']), 'I can only read.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Email Sam', 'draft' => true])->assertCreated();
    expect(FakeActionTool::$ran)->toBe(['send_note'])->and(Approval::query()->count())->toBe(2);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'You are read-only'));
});

it('simulates what the agent does in a conversation set to test, and hides archived conversations', function (): void {
    $agent = makeAgent($this, ['autonomy' => 'autopilot']);
    RuntimeAgent::fake(['Hi.', new ToolCall('c1', 'send_note', ['to' => 'sam@acme.com']), 'Sent (simulated).']);
    $conversation = $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Hello', 'draft' => true])->assertCreated()->json('data.conversation.id');
    $url = "{$this->base}/{$agent->id}/conversations/{$conversation}";

    $this->patchJson($url, ['test_mode' => true])->assertOk()->assertJsonPath('data.conversation.test_mode', true);
    $this->postJson("{$url}/messages", ['text' => 'Email Sam'])->assertStatus(202);
    expect(FakeActionTool::$ran)->toBe([]);

    $this->patchJson($url, ['archived' => true])->assertOk()->assertJsonPath('data.conversation.archived_at', fn (?string $at): bool => $at !== null);
    $this->getJson("{$this->base}/{$agent->id}/conversations")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}/{$agent->id}/conversations?archived=1")->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson($url, ['archived' => false])->assertOk()->assertJsonPath('data.conversation.archived_at', null);
});

it('gives the agent its Playbooks, skills and sub-agents, and keeps memory per agent', function (): void {
    $agent = makeAgent($this);
    $helper = makeAgent($this, ['name' => 'Researcher', 'description' => 'Finds facts']);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refund order', 'slug' => 'refund-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Tone', 'slug' => 'tone', 'description' => 'House tone', 'instructions' => 'Warm and short.']);
    foreach ([['playbook', $workflow->id], ['skill', $skill->id], ['subagent', $helper->id]] as [$kind, $ref]) {
        $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => $kind, 'ref' => $ref])->assertCreated();
    }

    RuntimeAgent::fake([new ToolCall('c1', 'use_skill', ['slug' => 'tone']), new ToolCall('c2', 'playbook_refund_order', ['input_json' => '{"order": "A1"}']), 'The refund waits for approval.']);
    $conversation = AgentConversation::query()->findOrFail($this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Refund A1', 'draft' => true])->json('data.conversation.id'));

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), '- tone: Tone (House tone)'));
    expect(Approval::query()->sole()->title)->toBe('Run the Playbook "Refund order"');

    $host = resolve(AgentHost::class);
    $session = Session::query()->findOrFail($conversation->runtime_session_id);
    expect($host->subagents($session)[0]->name)->toBe('researcher')
        ->and($host->memoryScope($session))->toBe("agent:{$agent->id}");
});

it('starts a published agent from a trigger, recording a run that settles with its answer', function (): void {
    $agent = makeAgent($this);
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'agent', 'target_id' => $agent->id, 'type' => TriggerType::Webhook, 'config' => ['prompt' => 'A new order arrived. Thank the customer.'], 'created_by' => $this->workspace->owner_id]);

    expect(resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['order' => 'A1'], 'd1'))->status)->toBe(TriggerEventStatus::Skipped);

    $this->postJson("{$this->base}/{$agent->id}/versions")->assertCreated();
    RuntimeAgent::fake(['Thanked the customer for order A1.']);
    resolve(TriggerIntake::class)->receive($trigger->refresh(), new IncomingEvent(TriggerType::Webhook, ['order' => 'A1'], 'd2'));

    $run = Run::query()->sole();
    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['reply'] ?? null)->toBe('Thanked the customer for order A1.')
        ->and(AgentConversation::query()->sole()->source)->toBe(ConversationSource::Trigger);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'A new order arrived.') && str_contains($prompt->prompt, '"order": "A1"'));
});

it("runs a triggered conversation with the trigger's own autonomy and test mode", function (): void {
    $agent = makeAgent($this);
    $this->postJson("{$this->base}/{$agent->id}/versions")->assertCreated();
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'agent', 'target_id' => $agent->id, 'type' => TriggerType::Webhook, 'config' => ['autonomy' => 'read_only', 'test_mode' => true], 'created_by' => $this->workspace->owner_id]);
    RuntimeAgent::fake(['Done.']);

    resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['order' => 'A1'], 'd1'));

    expect(AgentConversation::query()->sole())
        ->autonomy->toBe(AgentAutonomy::ReadOnly)
        ->test_mode->toBeTrue();
});

it('suggests trusting a Playbook a person keeps approving unchanged, then runs it without asking', function (): void {
    $agent = makeAgent($this);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refund order', 'slug' => 'refund-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'playbook', 'ref' => $workflow->id])->assertCreated();

    RuntimeAgent::fake([new ToolCall('c1', 'playbook_refund_order', ['input_json' => '{}']), 'Waiting.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Refund A1', 'draft' => true])->assertCreated();
    $held = App\Models\Runtime\ToolCall::query()->sole();

    foreach (range(1, 5) as $i) {
        $held->replicate()->fill(['tool_call_id' => "past-{$i}", 'status' => ToolCallStatus::Succeeded])->save();
    }

    $this->getJson("{$this->base}/{$agent->id}/trust")->assertOk()->assertJsonPath('data.suggestions.0.tool', 'playbook_refund_order')->assertJsonPath('data.suggestions.0.approvals', 5);
    $this->postJson("{$this->base}/{$agent->id}/trust", ['tool' => 'send_note'])->assertUnprocessable();
    $this->postJson("{$this->base}/{$agent->id}/trust", ['tool' => 'playbook_refund_order'])->assertOk()->assertJsonPath('data.trusted', ['playbook_refund_order'])->assertJsonCount(0, 'data.suggestions');

    RuntimeAgent::fake([new ToolCall('c2', 'playbook_refund_order', ['input_json' => '{}']), 'Refunded.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Refund A2', 'draft' => true])->assertCreated();
    expect(Approval::query()->count())->toBe(1);

    $this->deleteJson("{$this->base}/{$agent->id}/trust/playbook_refund_order")->assertOk()->assertJsonPath('data.trusted', []);
});

it('remembers an approved Playbook, and stops the agent when a rejection asks to, deciding in a batch', function (): void {
    $agent = makeAgent($this);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refund order', 'slug' => 'refund-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'playbook', 'ref' => $workflow->id])->assertCreated();

    RuntimeAgent::fake([new ToolCall('c1', 'playbook_refund_order', ['input_json' => '{}']), 'Refunded.', 'Done.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Refund A1', 'draft' => true])->assertCreated();
    $approvals = "/api/v1/workspaces/{$this->workspace->id}/approvals";

    $this->postJson("{$approvals}/".Approval::query()->sole()->id.'/decision', ['decision' => 'approve', 'remember' => true])->assertOk();
    $this->getJson("{$this->base}/{$agent->id}/trust")->assertOk()->assertJsonPath('data.trusted', ['playbook_refund_order']);

    RuntimeAgent::fake([new ToolCall('c2', 'wipe_records', []), 'Wiped.', 'Done.']);
    $conversation = AgentConversation::query()->findOrFail($this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Wipe it all', 'draft' => true])->assertCreated()->json('data.conversation.id'));
    $held = Approval::query()->where('status', 'pending')->sole();

    $this->postJson("{$approvals}/decisions", ['decisions' => array_fill(0, 101, ['id' => (string) Str::uuid(), 'decision' => 'reject'])])->assertJsonValidationErrors('decisions');
    $this->postJson("{$approvals}/decisions", ['decisions' => [['id' => $held->id, 'decision' => 'reject', 'stop' => true], ['id' => (string) Str::uuid(), 'decision' => 'approve']]])
        ->assertOk()
        ->assertJsonPath('data.approvals.0.status', 'rejected')
        ->assertJsonPath('data.skipped.0.reason', 'Not found.');

    expect(Turn::query()->where('session_id', $conversation->runtime_session_id)->latest()->first()?->status)->toBe(TurnStatus::Cancelled)
        ->and(FakeActionTool::$ran)->toBe([]);
});

it('does not let someone who only approves actions trust a tool for good', function (): void {
    $agent = makeAgent($this);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refund order', 'slug' => 'refund-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'x']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);
    $this->postJson("{$this->base}/{$agent->id}/tools", ['kind' => 'playbook', 'ref' => $workflow->id])->assertCreated();
    // Only whoever started the chat may decide its actions, so the editor starts it.
    $editor = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $editor->id, 'role' => 'editor', 'joined_at' => now()]);
    Passport::actingAs($editor);
    RuntimeAgent::fake([new ToolCall('c1', 'playbook_refund_order', ['input_json' => '{}']), 'Refunded.', 'Done.']);
    $this->postJson("{$this->base}/{$agent->id}/conversations", ['text' => 'Refund A1', 'draft' => true])->assertCreated();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/approvals/".Approval::query()->sole()->id.'/decision', ['decision' => 'approve', 'remember' => true])->assertOk();

    $this->getJson("{$this->base}/{$agent->id}/trust")->assertOk()->assertJsonPath('data.trusted', []);
});

it('lists, corrects and forgets what an agent remembers, and only its own memories', function (): void {
    $agent = makeAgent($this);
    $other = makeAgent($this, ['name' => 'Other']);
    $mine = Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => "agent:{$agent->id}", 'key' => 'refund_window', 'value' => '30 days', 'type' => 'fact']);
    $theirs = Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => "agent:{$other->id}", 'key' => 'tone', 'value' => 'formal', 'type' => 'fact']);

    $this->getJson("{$this->base}/{$agent->id}/memories?search=refund")->assertOk()->assertJsonCount(1, 'data.memories')->assertJsonPath('data.memories.0.value', '30 days');
    $this->getJson("{$this->base}/{$agent->id}/memories?search=%25")->assertOk()->assertJsonCount(0, 'data.memories');
    $this->patchJson("{$this->base}/{$agent->id}/memories/{$mine->id}", ['value' => '14 days'])->assertOk()->assertJsonPath('data.memory.value', '14 days');
    $this->deleteJson("{$this->base}/{$agent->id}/memories/{$theirs->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/{$agent->id}/memories/{$mine->id}")->assertNoContent();
    expect(Memory::query()->count())->toBe(1);
});

it('suggests rewritten instructions from the agent and its tools without saving them', function (): void {
    $agent = makeAgent($this, ['description' => 'Helps customers']);
    AgentInstructionsAgent::fake([['instructions' => 'You answer support questions politely.', 'summary' => 'Added a tone rule.']]);

    $this->postJson("{$this->base}/{$agent->id}/instructions/improve", ['change' => 'Be more polite'])->assertOk()
        ->assertJsonPath('data.instructions', 'You answer support questions politely.')->assertJsonPath('data.summary', 'Added a tone rule.');

    AgentInstructionsAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Requested change: Be more polite') && str_contains($prompt->prompt, 'Answer support questions.'));
    expect($agent->refresh()->instructions)->toBe('Answer support questions.');
});

it('pages through agents that share one timestamp without skipping any', function (): void {
    $ids = collect(range(1, 51))->map(fn (): string => makeAgent($this)->id);
    Agent::query()->update(['updated_at' => now()]);

    $first = $this->getJson($this->base)->assertOk();
    $second = $this->getJson($this->base.'?cursor='.$first->json('meta.next_cursor'))->assertOk();
    $seen = [...array_column($first->json('data'), 'id'), ...array_column($second->json('data'), 'id')];

    expect($seen)->toHaveCount(51)->and(collect($seen)->unique()->sort()->values()->all())->toBe($ids->sort()->values()->all());
});
