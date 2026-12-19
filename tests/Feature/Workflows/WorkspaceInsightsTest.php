<?php

declare(strict_types=1);

use App\Actions\Agents\StartAgentConversation;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Agents\ConversationSource;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Folder;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greeter', 'slug' => 'greeter-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [['key' => 'a', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => ' hi ']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($this->workflow);
});

it('reports how runs went, where credits went, and the steps the member used lately', function (): void {
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/runs", ['input' => []])->assertStatus(202);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/runs", ['input' => []])->assertStatus(202);
    expect(CreditTransaction::query()->where('source_type', 'node_run')->count())->toBe(NodeRun::query()->count());
    CreditTransaction::query()->update(['credits' => 15]);

    $this->getJson("{$this->base}/dashboard/run-stats?days=7")->assertOk()
        ->assertJsonPath('data.totals.runs', 2)->assertJsonPath('data.totals.success_rate', 1)->assertJsonCount(7, 'data.series')->assertJsonPath('data.top_workflows.0.name', 'Greeter');
    $this->getJson("{$this->base}/dashboard/credit-usage?days=7")->assertOk()
        ->assertJsonPath('data.total_credits', 30)->assertJsonPath('data.by_kind.0.kind', 'node_run')->assertJsonPath('data.top_workflows.0.credits', 30)->assertJsonPath('data.top_agents', []);
    $this->getJson("{$this->base}/billing/usage-insights")->assertOk()->assertJsonPath('data.total_credits', 30);
    ModelUsageDaily::query()->create(['date' => today(), 'workspace_id' => $this->workspace->id, 'provider' => 'openai', 'model' => 'gpt-secret-backend', 'own_key' => true, 'calls' => 3, 'input_tokens' => 9, 'output_tokens' => 6]);
    $this->getJson("{$this->base}/dashboard/credit-usage?days=7")->assertOk()
        ->assertJsonPath('data.models.0', ['model' => 'Other model', 'source' => 'Your OpenAI key', 'own_key' => true, 'calls' => 3, 'input_tokens' => 9, 'output_tokens' => 6]);
    $this->getJson("{$this->base}/nodes/recently-used")->assertOk()->assertJsonPath('data.nodes.0.type', 'string');
    expect(Run::query()->count())->toBe(2);
});

it('says what would break if a connected account went away', function (): void {
    syncSetup('connectors');
    $credential = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'gmail')->sole()->id, 'scope' => ConnectorCredentialScope::Team, 'name' => 'Team Gmail', 'data' => ['access_token' => 'y']]);
    WorkflowNode::query()->where('workflow_id', $this->workflow->id)->update(['config' => ['credential_id' => $credential->id]]);
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Mailer', 'slug' => 'mailer']);
    AgentTool::query()->create(['agent_id' => $agent->id, 'kind' => 'node', 'ref' => 'gmail_send_email', 'config' => ['credential_id' => $credential->id]]);

    $this->getJson("{$this->base}/connector-credentials/{$credential->id}/usage")->assertOk()
        ->assertJsonPath('data.usage.workflows.0.name', 'Greeter')->assertJsonPath('data.usage.agents.0.name', 'Mailer')->assertJsonPath('data.usage.knowledge_sources', [])->assertJsonPath('data.usage.total', 2);
});

it('lists time zones and moves agents into a folder', function (): void {
    $this->getJson('/api/v1/timezones')->assertOk()->assertJsonFragment(['id' => 'Asia/Kolkata', 'offset' => '+05:30']);

    $folder = Folder::query()->create(['workspace_id' => $this->workspace->id, 'type' => 'agent', 'name' => 'Support']);
    $workflowFolder = Folder::query()->create(['workspace_id' => $this->workspace->id, 'type' => 'workflow', 'name' => 'Flows']);
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Helper', 'slug' => 'helper']);

    $this->postJson("{$this->base}/folders/move-agents", ['agent_ids' => [$agent->id], 'folder_id' => $workflowFolder->id])->assertUnprocessable();
    $this->postJson("{$this->base}/folders/move-agents", ['agent_ids' => [$agent->id], 'folder_id' => $folder->id])->assertOk();
    expect($agent->refresh()->folder_id)->toBe($folder->id);
});

it('counts what each agent\'s conversations spent', function (): void {
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Helper', 'slug' => 'helper']);
    $conversation = resolve(StartAgentConversation::class)->handle($agent, $this->workspace->owner, ConversationSource::Test, onDraft: true);
    $session = $conversation->runtimeSession;
    $message = $session?->messages()->create(['role' => 'user', 'content' => 'Hi']);
    $session?->turns()->create(['user_message_id' => $message?->id, 'status' => 'completed', 'credits' => 40]);

    $this->getJson("{$this->base}/dashboard/credit-usage")->assertOk()->assertJsonPath('data.top_agents.0.name', 'Helper')->assertJsonPath('data.top_agents.0.credits', 40);
});
