<?php

declare(strict_types=1);

use App\Actions\Agents\PublishAgentVersion;
use App\Actions\Agents\StartAgentConversation;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Agents\ConversationSource;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\TurnStatus;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Agents\Agent;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Auth\ApiKey;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\Run;
use App\Models\Runtime\Turn;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Tools\ToolRegistry;
use Database\Seeders\ConnectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::prefix('api/public/v1')->as('public.')->middleware(['api', 'public-api.enabled', 'api-key', 'throttle:public-api'])->group(function (): void {
        foreach (['workflows', 'runs', 'agents', 'integrations'] as $area) {
            require base_path("routes/api/public/{$area}.php");
        }
    });
    $this->base = '/api/public/v1';
    $this->workspace = Workspace::factory()->create();
    $this->elsewhere = Workspace::factory()->create();
});

/** Make a key of a workspace and get its plain text. */
function publicKey(Workspace $workspace, array $abilities = ['*']): string
{
    $key = ApiKey::generate();
    ApiKey::query()->create(['workspace_id' => $workspace->id, 'name' => 'Integration', 'hashed_key' => ApiKey::hash($key), 'abilities' => $abilities]);

    return $key;
}

/** Make a published agent whose tools include one that waits for approval. */
function publicAgent(Workspace $workspace): Agent
{
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('wipe_records', ActionEffect::Destructive)];
        }
    });
    $agent = Agent::query()->create(['workspace_id' => $workspace->id, 'name' => 'Helper', 'slug' => 'helper', 'instructions' => 'Secret policy.']);
    resolve(PublishAgentVersion::class)->handle($agent, $workspace->owner);

    return $agent->refresh();
}

it('builds, checks, publishes and runs a workflow, and reads its steps', function (): void {
    Http::fake(['example.com/*' => Http::response('<rss version="2.0"><channel><title>News</title><link>https://example.com</link></channel></rss>')]);
    $this->withToken(publicKey($this->workspace));
    $id = $this->postJson("{$this->base}/workflows", ['name' => 'Feed', 'slug' => 'feed'])->assertCreated()->json('data.workflow.id');
    $this->postJson("{$this->base}/workflows", ['name' => 'Feed', 'slug' => 'feed'])->assertJsonValidationErrors('slug');
    $this->patchJson("{$this->base}/workflows/{$id}", ['name' => 'News feed'])->assertOk()->assertJsonPath('data.workflow.name', 'News feed');
    $this->postJson("{$this->base}/workflows/{$id}/graph/validate")->assertOk()->assertJsonPath('data.valid', false);

    $graph = ['nodes' => [['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => 'https://example.com/feed']]], 'edges' => []];
    $this->putJson("{$this->base}/workflows/{$id}/graph", $graph)->assertOk()->assertJsonPath('data.graph.nodes.0.key', 'read');
    $this->getJson("{$this->base}/workflows/{$id}/graph")->assertOk()->assertJsonPath('data.has_unpublished_changes', true);
    $this->postJson("{$this->base}/workflows/{$id}/graph/validate")->assertOk()->assertJsonPath('data.valid', true);
    $this->postJson("{$this->base}/workflows/{$id}/versions", ['notes' => 'First'])->assertCreated()->assertJsonPath('data.version.version', 1)->assertJsonPath('data.workflow.is_published', true);
    $this->getJson("{$this->base}/workflows/{$id}/interface")->assertOk()->assertJsonPath('data.interface.published', true);

    $run = $this->postJson("{$this->base}/workflows/{$id}/runs", ['input' => ['a' => 1]])->assertStatus(202)->assertJsonPath('data.run.trigger_type', 'api')->json('data.run.id');
    $this->getJson("{$this->base}/runs/{$run}")->assertOk()->assertJsonPath('data.run.workflow_id', $id);
    $step = $this->getJson("{$this->base}/runs/{$run}/node-runs")->assertOk()->assertJsonPath('data.node_runs.0.key', 'read')->json('data.node_runs.0.id');
    $this->getJson("{$this->base}/runs/{$run}/node-runs/{$step}")->assertOk()->assertJsonMissingPath('data.node_run.state');
    $this->postJson("{$this->base}/runs/{$run}/cancel")->assertConflict();
    $this->postJson("{$this->base}/runs/{$run}/retry")->assertStatus(202);
    $this->getJson("{$this->base}/runs?workflow_id={$id}&per_page=1")->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');

    expect(Workflow::query()->sole()->created_by)->toBeNull();
    $this->deleteJson("{$this->base}/workflows/{$id}")->assertNoContent();
    $this->getJson("{$this->base}/workflows")->assertOk()->assertJsonCount(0, 'data.workflows');
});

it('cancels a run that is still going', function (): void {
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $this->workspace->id, 'status' => RunStatus::Running]);

    $this->withToken(publicKey($this->workspace))->postJson("{$this->base}/runs/{$run->id}/cancel")->assertOk()->assertJsonPath('data.run.status', 'cancelled');
});

it('talks with an agent and decides what it asks to do', function (): void {
    $agent = publicAgent($this->workspace);
    RuntimeAgent::fake([new ToolCall('call_1', 'wipe_records', ['to' => 'old']), 'Waiting for your decision.', 'All wiped.']);
    $key = publicKey($this->workspace);
    $this->withToken($key);

    $listed = $this->getJson("{$this->base}/agents")->assertOk()->assertJsonPath('data.agents.0.id', $agent->id);
    expect($listed->getContent())->not->toContain('Secret policy');

    $session = $this->postJson("{$this->base}/agents/{$agent->id}/sessions")->assertCreated()->assertJsonPath('data.session.status', 'idle')->json('data.session.id');
    $path = "{$this->base}/agents/{$agent->id}/sessions/{$session}";
    $this->postJson("{$path}/messages", [])->assertJsonValidationErrors('message');
    $this->postJson("{$path}/messages", ['message' => 'Wipe the old records'])->assertOk()->assertJsonPath('data.message.content', 'Waiting for your decision.')->assertJsonPath('data.message.awaiting_approval', true);
    $this->getJson($path)->assertOk()->assertJsonPath('data.session.status', 'awaiting_approval')->assertJsonPath('data.session.messages.1.awaiting_approval', true);

    $action = $this->getJson("{$path}/actions")->assertOk()->assertJsonPath('data.actions.0.tool_name', 'wipe_records')->json('data.actions.0.id');
    expect(FakeActionTool::$ran)->toBe([]);
    $decision = ['decisions' => [['action_id' => $action, 'decision' => 'approve', 'note' => 'Go on']]];
    $this->postJson("{$path}/actions/decisions", $decision)->assertOk()->assertJsonPath('data.actions.0.status', 'succeeded');
    $this->postJson("{$path}/actions/decisions", $decision)->assertConflict();

    $this->getJson($path)->assertJsonPath('data.session.status', 'idle')->assertJsonCount(3, 'data.session.messages')->assertJsonPath('data.session.messages.2.content', 'All wiped.');
    expect(FakeActionTool::$ran)->toBe(['wipe_records'])
        ->and(Approval::query()->sole()->getAttribute('decision_channel'))->toBe('api');
});

it('answers 202 with the turn when the reply is still being written', function (): void {
    Bus::fake([RunTurnJob::class]);
    $agent = publicAgent($this->workspace);
    $this->withToken(publicKey($this->workspace));
    $path = "{$this->base}/agents/{$agent->id}/sessions/".$this->postJson("{$this->base}/agents/{$agent->id}/sessions")->json('data.session.id');

    $sent = $this->postJson("{$path}/messages", ['message' => 'Hello', 'wait' => false])->assertStatus(202)->assertJsonPath('data.message', null)->assertJsonPath('data.session.status', 'answering');

    expect(Turn::query()->find($sent->json('data.turn_id'))?->status)->toBe(TurnStatus::Queued);
});

it('cannot decide for named people, or an action of another session', function (): void {
    $agent = publicAgent($this->workspace);
    RuntimeAgent::fake([new ToolCall('call_1', 'wipe_records', ['to' => 'old']), 'Waiting.']);
    $this->withToken(publicKey($this->workspace));
    $first = $this->postJson("{$this->base}/agents/{$agent->id}/sessions")->json('data.session.id');
    $second = $this->postJson("{$this->base}/agents/{$agent->id}/sessions")->json('data.session.id');
    $sessions = "{$this->base}/agents/{$agent->id}/sessions";
    $this->postJson("{$sessions}/{$first}/messages", ['message' => 'Wipe'])->assertOk();
    $decision = ['decisions' => [['action_id' => $this->getJson("{$sessions}/{$first}/actions")->json('data.actions.0.id'), 'decision' => 'approve']]];

    $this->postJson("{$sessions}/{$second}/actions/decisions", $decision)->assertNotFound();
    Approval::query()->sole()->update(['approver_ids' => [$this->workspace->owner_id]]);
    $this->postJson("{$sessions}/{$first}/actions/decisions", $decision)->assertForbidden();
    expect(FakeActionTool::$ran)->toBe([]);
});

it('never shows a member\'s own chat with the agent', function (): void {
    $agent = publicAgent($this->workspace);
    $chat = resolve(StartAgentConversation::class)->handle($agent, $this->workspace->owner, ConversationSource::Test);

    $this->withToken(publicKey($this->workspace))->getJson("{$this->base}/agents/{$agent->id}/sessions/{$chat->id}")->assertNotFound();
});

it('adds and removes team accounts without ever showing their secrets or a member\'s own account', function (): void {
    $this->seed(ConnectorSeeder::class);
    $oauth = Connector::query()->where('key', 'gmail')->sole();
    $typed = Connector::query()->where('key', 'tavily')->sole();
    $personal = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $oauth->id, 'created_by' => $this->workspace->owner_id, 'scope' => ConnectorCredentialScope::Personal, 'name' => 'Mine', 'data' => ['access_token' => 'x']]);
    $data = collect($typed->fields)->mapWithKeys(fn (array $field): array => [$field['name'] => 'very-secret-value'])->all();
    $this->withToken(publicKey($this->workspace));

    $this->getJson("{$this->base}/connectors")->assertOk()->assertJsonFragment(['key' => 'tavily', 'is_oauth' => false]);
    $this->postJson("{$this->base}/connector-credentials", ['connector_id' => $oauth->id, 'name' => 'No', 'data' => ['access_token' => 'x']])->assertUnprocessable();
    $this->postJson("{$this->base}/connector-credentials", ['connector_id' => $typed->id, 'name' => 'No', 'data' => []])->assertUnprocessable();
    $created = $this->postJson("{$this->base}/connector-credentials", ['connector_id' => $typed->id, 'name' => 'Search', 'data' => $data, 'scope' => 'personal'])->assertCreated();
    expect($created->getContent())->not->toContain('very-secret-value')
        ->and(AuditLog::query()->latest('id')->first()?->getAttribute('actor_label'))->toBe('api_key:Integration');

    $this->getJson("{$this->base}/connector-credentials")->assertOk()->assertJsonCount(1, 'data.connector_credentials');
    $this->getJson("{$this->base}/connector-credentials/{$personal->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/connector-credentials/{$personal->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/connector-credentials/{$created->json('data.connector_credential.id')}")->assertNoContent();
});

it('keeps another workspace\'s things out of reach', function (): void {
    $agent = publicAgent($this->workspace);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Mine', 'slug' => 'mine']);
    $run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $workflow->id, 'workflow_id' => $workflow->id]);
    $this->withToken(publicKey($this->elsewhere));

    foreach (["workflows/{$workflow->id}", "workflows/{$workflow->id}/graph", "workflows/{$workflow->id}/interface", "runs/{$run->id}", "runs/{$run->id}/node-runs", "agents/{$agent->id}"] as $path) {
        $this->getJson("{$this->base}/{$path}")->assertNotFound();
    }

    foreach (["workflows/{$workflow->id}/runs", "workflows/{$workflow->id}/versions", "workflows/{$workflow->id}/graph/validate", "runs/{$run->id}/cancel", "runs/{$run->id}/retry", "agents/{$agent->id}/sessions"] as $path) {
        $this->postJson("{$this->base}/{$path}")->assertNotFound();
    }

    $this->deleteJson("{$this->base}/workflows/{$workflow->id}")->assertNotFound();
    $this->getJson("{$this->base}/runs")->assertOk()->assertJsonPath('meta.total', 0);
});

it('lets a key do only what its abilities allow', function (string $ability, array $allowed): void {
    $this->withToken(publicKey($this->workspace, [$ability]));

    foreach (['workflows' => 'workflows:read', 'runs' => 'runs:read', 'agents' => 'agents:invoke', 'connectors' => 'connectors:manage'] as $path => $needs) {
        $this->getJson("{$this->base}/{$path}")->assertStatus(in_array($needs, $allowed, true) ? 200 : 403);
    }

    $this->postJson("{$this->base}/workflows", ['name' => 'New'])->assertStatus($ability === 'workflows:write' ? 201 : 403);
})->with([
    ['workflows:read', ['workflows:read']],
    ['workflows:write', []],
    ['runs:read', ['runs:read']],
    ['agents:invoke', ['agents:invoke']],
    ['connectors:manage', ['connectors:manage']],
]);

it('limits each key on its own, not everyone behind one address', function (): void {
    $busy = publicKey($this->workspace);
    $quiet = publicKey($this->elsewhere);

    foreach (range(1, 60) as $call) {
        $this->withToken($busy)->getJson("{$this->base}/me")->assertOk();
    }

    $this->withToken($busy)->getJson("{$this->base}/me")->assertTooManyRequests();
    $this->withToken($quiet)->getJson("{$this->base}/me")->assertOk();
});

it('answers nothing while switched off', function (): void {
    config()->set('app.public_api_enabled', false);

    $this->withToken(publicKey($this->workspace))->getJson("{$this->base}/workflows")->assertNotFound();
});
