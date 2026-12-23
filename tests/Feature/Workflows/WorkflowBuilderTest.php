<?php

declare(strict_types=1);

use App\Ai\Agents\Workflows\WorkflowBuilderAgent;
use App\Ai\Agents\Workflows\WorkflowExplanationAgent;
use App\Ai\Agents\Workflows\WorkflowImprovementAgent;
use App\Ai\Agents\Workflows\WorkflowNodeConfigAgent;
use App\Ai\Agents\Workflows\WorkflowNodeSuggestionAgent;
use App\Enums\Workflows\BuilderSessionStatus;
use App\Enums\Workspaces\Role;
use App\Events\Workflows\BuilderActivity;
use App\Models\Ai\ModelCatalog;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $assistant = ModelCatalog::query()->create(['slug' => 'workflow-builder-assistant', 'display_name' => 'Builder', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $assistant->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/workflow-builder-sessions";
    Passport::actingAs($this->workspace->owner);
});

/** A node that reads a feed. */
function feedStep(string $key = 'read'): array
{
    return ['key' => $key, 'type' => 'rss_read', 'config' => ['url' => 'https://example.com/feed'], 'position' => ['x' => 0, 'y' => 0]];
}

it('builds a draft through the agent tools, streams the reply and records what changed', function (): void {
    Event::fake([BuilderActivity::class]);
    WorkflowBuilderAgent::fake([
        new ToolCall('call_1', 'add_node', ['key' => 'read', 'type' => 'rss_read', 'config_json' => '{"url":"https://example.com/feed"}']),
        new ToolCall('call_2', 'add_node', ['key' => 'bad', 'type' => 'nope']),
        'I added a feed reader.',
    ]);

    $this->getJson("{$this->base}/model-availability")->assertOk()->assertJsonPath('data.is_available', true);

    $response = $this->postJson($this->base, ['title' => 'Digest', 'prompt' => 'Read my feed'])->assertCreated();
    $session = WorkflowBuilderSession::query()->findOrFail($response->json('data.session.id'));
    $reply = $session->messages()->where('role', 'assistant')->sole();

    expect($reply->processing_status->value)->toBe('completed')
        ->and($reply->content)->toBe('I added a feed reader.')
        ->and($reply->actions)->toBe([['type' => 'node_added', 'key' => 'read', 'node_type' => 'rss_read']])
        ->and($reply->draft_version_id)->not->toBeNull()
        ->and($session->refresh()->currentGraph()['nodes'])->toHaveCount(1)
        ->and($session->draft_lock_version)->toBe(1);

    Event::assertDispatched(BuilderActivity::class, fn (BuilderActivity $event): bool => $event->type === 'tool-result' && $event->payload['name'] === 'add_node' && str_contains((string) $event->payload['output'], 'There is no node for type [nope]'));
    Event::assertDispatched(BuilderActivity::class, fn (BuilderActivity $event): bool => $event->type === 'draft');
    Event::assertDispatched(BuilderActivity::class, fn (BuilderActivity $event): bool => $event->type === 'status' && $event->payload['status'] === 'completed');

    $this->getJson("{$this->base}/{$session->id}")->assertOk()->assertJsonCount(2, 'data.session.messages')->assertJsonPath('data.session.draft_graph.nodes.0.key', 'read');
});

it('answers with several models on offer and says which one replied', function (): void {
    ModelCatalog::query()->create(['slug' => 'claude-a', 'display_name' => 'Claude A', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => false]);
    ModelCatalog::query()->create(['slug' => 'claude-b', 'display_name' => 'Claude B', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => false]);
    ModelCatalog::query()->where('slug', 'workflow-builder-assistant')->sole()->routes()->delete();

    $this->getJson("{$this->base}/model-availability")->assertOk()->assertJsonPath('data.is_available', false);

    ModelCatalog::query()->where('slug', 'workflow-builder-assistant')->sole()->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    WorkflowBuilderAgent::fake(['Done.']);
    $session = $this->postJson($this->base, ['title' => 'Digest', 'prompt' => 'Read my feed'])->assertCreated()->json('data.session.id');

    $this->getJson("{$this->base}/{$session}/messages")->assertOk()
        ->assertJsonPath('data.messages.1.model.slug', 'workflow-builder-assistant')
        ->assertJsonPath('data.messages.1.model.is_default', true)
        ->assertJsonPath('data.messages.1.model.brand', null);
});

it('reads the files sent with a builder message', function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    WorkflowBuilderAgent::fake(['Started.', 'I read your spec.']);
    $session = WorkflowBuilderSession::query()->findOrFail($this->postJson($this->base, ['title' => 'Digest', 'prompt' => 'Read my feed'])->assertCreated()->json('data.session.id'));

    $this->post("{$this->base}/{$session->id}/messages", ['files' => [UploadedFile::fake()->createWithContent('spec.md', 'Send a digest every Monday.')]], ['Accept' => 'application/json'])
        ->assertCreated();

    $sent = $session->messages()->where('role', 'user')->latest()->latest('id')->firstOrFail();
    expect($sent->attachments)->toHaveCount(1)
        ->and(Artifact::query()->findOrFail($sent->attachments[0])->filename)->toBe('spec.md');
    WorkflowBuilderAgent::assertPrompted(fn (AgentPrompt $prompt): bool => count($prompt->attachments) === 1);
    $this->getJson("{$this->base}/{$session->id}/messages")->assertOk()->assertJsonPath('data.messages.2.attachments', $sent->attachments);
});

it('syncs the canvas, refuses a stale copy, and undoes to a snapshot', function (): void {
    $id = $this->postJson($this->base, ['title' => 'Canvas'])->assertCreated()->json('data.session.id');

    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 0, 'nodes' => [feedStep()], 'edges' => []])->assertOk()->assertJsonPath('data.session.draft_lock_version', 1);
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 0, 'nodes' => [], 'edges' => []])->assertConflict();
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 1, 'nodes' => [feedStep(), ['key' => 'x', 'type' => 'nope']], 'edges' => []])->assertUnprocessable();
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 1, 'nodes' => [feedStep(), feedStep('again')], 'edges' => [['from' => 'read', 'to' => 'again']]])->assertOk();

    $versions = $this->getJson("{$this->base}/{$id}/versions")->assertOk()->assertJsonCount(2, 'data')->json('data');
    $this->postJson("{$this->base}/{$id}/versions/{$versions[1]['id']}/restore", ['draft_lock_version' => 1])->assertConflict();
    $this->postJson("{$this->base}/{$id}/versions/{$versions[1]['id']}/restore", ['draft_lock_version' => 2])->assertOk()->assertJsonCount(1, 'data.session.draft_graph.nodes');
});

it('promotes a draft into a new workflow, then refuses to overwrite edits made elsewhere', function (): void {
    $id = $this->postJson($this->base, ['title' => 'Promoted'])->json('data.session.id');
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 0, 'nodes' => [feedStep()], 'edges' => []])->assertOk();

    $workflowId = $this->postJson("{$this->base}/{$id}/promote")->assertOk()->assertJsonPath('data.workflow.name', 'Promoted')->json('data.workflow.id');
    expect(WorkflowBuilderSession::query()->find($id)->status)->toBe(BuilderSessionStatus::Promoted)
        ->and(Workflow::query()->findOrFail($workflowId)->nodes()->count())->toBe(1);

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/workflows/{$workflowId}/graph", ['nodes' => [], 'edges' => []])->assertOk();
    $this->postJson("{$this->base}/{$id}/promote")->assertConflict();
    $this->postJson("{$this->base}/{$id}/promote", ['overwrite' => true])->assertOk();
    expect(Workflow::query()->count())->toBe(1);
});

it('opens a session on a workflow, archives it read-only, and keeps other members and workspaces out', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Existing', 'slug' => 'existing']);
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/workflows/{$workflow->id}/graph", ['nodes' => [feedStep()], 'edges' => []])->assertOk();

    $id = $this->postJson($this->base, ['workflow_id' => $workflow->id])->assertCreated()->assertJsonPath('data.session.title', 'Existing')->json('data.session.id');
    $this->getJson("{$this->base}/{$id}/versions")->assertJsonPath('data.0.label', 'Loaded from Existing');

    $this->patchJson("{$this->base}/{$id}", ['status' => 'archived'])->assertOk();
    $this->getJson($this->base)->assertJsonCount(0, 'data');
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 1, 'nodes' => [], 'edges' => []])->assertConflict();
    $this->patchJson("{$this->base}/{$id}", ['status' => 'active'])->assertOk()->assertJsonPath('data.session.status', 'promoted');

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->getJson("{$this->base}/{$id}")->assertForbidden();

    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $this->getJson("/api/v1/workspaces/{$other->id}/workflow-builder-sessions/{$id}")->assertNotFound();
});

it('refuses a second message while a reply is still being written', function (): void {
    $id = $this->postJson($this->base, ['title' => 'Busy'])->json('data.session.id');
    WorkflowBuilderSession::query()->findOrFail($id)->messages()->create(['role' => 'assistant', 'content' => '', 'processing_status' => 'processing']);

    $this->postJson("{$this->base}/{$id}/messages", ['message' => 'Hello'])->assertConflict();
});

it('suggests, configures, explains and reviews a draft, keeping only real steps and types', function (): void {
    $id = $this->postJson($this->base, ['title' => 'Assist'])->json('data.session.id');
    $this->postJson("{$this->base}/{$id}/assist/explain")->assertUnprocessable();
    $this->patchJson("{$this->base}/{$id}/draft", ['draft_lock_version' => 0, 'nodes' => [feedStep()], 'edges' => []])->assertOk();

    WorkflowNodeSuggestionAgent::fake([['suggestions' => [
        ['type' => 'rss_read', 'reason' => 'Read another feed.', 'connect_from' => 'read'],
        ['type' => 'rss_read', 'reason' => 'Duplicate.'],
        ['type' => 'made_up', 'reason' => 'Not a node.'],
    ]]]);
    $this->postJson("{$this->base}/{$id}/assist/suggest-nodes", ['note' => 'more feeds'])->assertOk()
        ->assertJsonCount(1, 'data.suggestions')->assertJsonPath('data.suggestions.0.connect_from', 'read');

    WorkflowNodeConfigAgent::fake([['config_json' => '{"url":"not a url"}', 'explanation' => 'Reads it.', 'needs_from_user' => ['The feed address']]]);
    $this->postJson("{$this->base}/{$id}/assist/configure-node", ['key' => 'read', 'instruction' => 'Read the blog'])->assertOk()
        ->assertJsonPath('data.proposal.type', 'rss_read')->assertJsonPath('data.proposal.needs_from_user', ['The feed address']);
    $this->postJson("{$this->base}/{$id}/assist/configure-node", ['key' => 'missing', 'instruction' => 'x'])->assertUnprocessable();
    $this->postJson("{$this->base}/{$id}/assist/configure-node", ['instruction' => 'x'])->assertJsonValidationErrors(['type', 'key']);

    WorkflowExplanationAgent::fake([['summary' => 'Reads a feed.', 'steps' => [['key' => 'read', 'description' => 'Reads it.'], ['key' => 'ghost', 'description' => 'x']]]]);
    $this->postJson("{$this->base}/{$id}/assist/explain")->assertOk()->assertJsonCount(1, 'data.explanation.steps');

    WorkflowImprovementAgent::fake([['improvements' => [['title' => 'Handle failures', 'description' => 'Add an error path.', 'priority' => 'urgent', 'node_keys' => ['read', 'ghost'], 'suggested_type' => 'made_up'], ['title' => '', 'description' => 'dropped', 'priority' => 'low']]]]);
    $this->postJson("{$this->base}/{$id}/assist/suggest-improvements")->assertOk()
        ->assertJsonCount(1, 'data.improvements')
        ->assertJsonPath('data.improvements.0.priority', 'medium')
        ->assertJsonPath('data.improvements.0.node_keys', ['read'])
        ->assertJsonPath('data.improvements.0.suggested_type', null);
});

it('lets an app that reconnects catch up on a reply\'s stream from the last event it saw', function (): void {
    Event::fake([BuilderActivity::class]);
    WorkflowBuilderAgent::fake(['Here is your digest.']);

    $session = WorkflowBuilderSession::query()->findOrFail($this->postJson($this->base, ['title' => 'Digest', 'prompt' => 'Read my feed'])->assertCreated()->json('data.session.id'));
    $reply = $session->messages()->where('role', 'assistant')->sole();
    $url = "{$this->base}/{$session->id}/messages/{$reply->id}/stream";

    $all = $this->getJson($url)->assertOk()->assertJsonPath('data.done', true)->assertJsonPath('data.truncated', false)->json('data');

    expect($all['events'])->not->toBeEmpty()
        ->and(array_column($all['events'], 'seq'))->toBe(range(1, $all['head']))
        ->and(array_column(array_column($all['events'], 'data'), 'seq'))->toBe(range(1, $all['head']))
        ->and($all['events'][0]['event'])->toBe('builder.status')
        ->and(collect($all['events'])->where('event', 'builder.delta')->pluck('data.delta')->implode(''))->toBe('Here is your digest.');

    $rest = $this->getJson("{$url}?after_seq=1")->assertOk()->json('data.events');
    expect(array_column($rest, 'seq'))->toBe(range(2, $all['head']));

    Event::assertDispatched(BuilderActivity::class, fn (BuilderActivity $event): bool => $event->seq === $all['head']);
});

it('archives a promoted session, unarchives it as promoted, and deletes it with its messages but not its workflow', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Live', 'slug' => 'live']);
    $session = WorkflowBuilderSession::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'workflow_id' => $workflow->id, 'title' => 'Draft', 'status' => BuilderSessionStatus::Promoted]);
    $message = $session->messages()->create(['role' => 'user', 'content' => 'Read a feed']);

    $this->patchJson("{$this->base}/{$session->id}", ['status' => 'archived', 'title' => 'Old draft'])->assertOk()->assertJsonPath('data.session.status', 'archived')->assertJsonPath('data.session.title', 'Old draft');
    $this->patchJson("{$this->base}/{$session->id}", ['status' => 'active'])->assertOk()->assertJsonPath('data.session.status', 'promoted')->assertJsonPath('data.session.title', 'Old draft');
    $this->deleteJson("{$this->base}/{$session->id}")->assertNoContent();

    $this->assertModelMissing($session);
    $this->assertModelMissing($message);
    $this->assertModelExists($workflow);
});
