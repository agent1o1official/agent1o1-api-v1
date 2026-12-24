<?php

declare(strict_types=1);

use App\Actions\Agents\StartAgentConversation;
use App\Actions\Billing\DeductCredits;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Agents\ConversationSource;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Workflows\Folder;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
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

it('shows those who manage billing which members spent most, on runs and on chats', function (): void {
    $member = User::factory()->create(['name' => 'Ada']);
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Viewer]);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/runs", ['input' => []])->assertStatus(202);
    CreditTransaction::query()->update(['credits' => 15]);
    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'host' => 'orb']);
    $message = $session->messages()->create(['role' => 'user', 'content' => 'Hi']);
    $turn = $session->turns()->create(['user_message_id' => $message->id, 'status' => 'completed']);
    resolve(DeductCredits::class)->handle($this->workspace, 40, $turn);
    resolve(DeductCredits::class)->handle($this->workspace, 5, $message);
    resolve(DeductCredits::class)->handle($this->workspace, 100, $this->workspace);

    $this->getJson("{$this->base}/billing/usage-insights")->assertOk()->assertJsonPath('data.top_members', [
        ['id' => $member->id, 'name' => 'Ada', 'credits' => 45, 'count' => 2],
        ['id' => $this->workspace->owner->id, 'name' => $this->workspace->owner->name, 'credits' => 15, 'count' => 1],
    ]);

    Passport::actingAs($member);
    $this->getJson("{$this->base}/billing/usage-insights")->assertOk()->assertJsonPath('data.total_credits', 160)->assertJsonPath('data.top_members', null);
});

it('counts cancelled runs against success, leaves out step tests, and shows run times, top-ups and the billing period', function (): void {
    $run = fn (array $attributes): Run => Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'workflow_id' => $this->workflow->id, 'status' => RunStatus::Completed, 'started_at' => now()->subSeconds(4), 'finished_at' => now(), ...$attributes]);
    $run([]);
    $run(['status' => RunStatus::Failed, 'started_at' => now()->subSeconds(2)]);
    $run(['status' => RunStatus::Cancelled, 'started_at' => now()->subSeconds(6)]);
    $run(['status' => RunStatus::Running, 'finished_at' => null]);
    $run(['trigger_type' => 'node_test']);
    Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Loop child', 'slug' => 'loop-child', 'is_internal' => true]);
    resolve(UsagePeriods::class)->current($this->workspace)->update(['credits_limit' => 100]);
    resolve(CreditWallet::class)->grant($this->workspace, CreditGrantSource::Topup, 500);
    resolve(DeductCredits::class)->handle($this->workspace, 130, $this->workspace->owner);
    $this->workflow->delete();

    $this->getJson("{$this->base}/dashboard/run-stats")->assertOk()
        ->assertJsonPath('data.days', 30)
        ->assertJsonPath('data.totals.runs', 4)->assertJsonPath('data.totals.cancelled', 1)->assertJsonPath('data.totals.by_status.awaiting_approval', 0)
        ->assertJsonPath('data.totals.success_rate', 0.3333)->assertJsonPath('data.totals.avg_duration_ms', 4000)
        ->assertJsonPath('data.in_flight', 1)->assertJsonPath('data.in_flight_by_status.running', 1)
        ->assertJsonPath('data.top_workflows.0.name', 'Greeter')->assertJsonPath('data.top_workflows.0.failed', 1);
    $this->getJson("{$this->base}/dashboard/credit-usage")->assertOk()->assertJsonPath('data.topup_credits', 130)->assertJsonPath('data.series.29.topup_credits', 130);
    $this->getJson("{$this->base}/dashboard")->assertOk()
        ->assertJsonPath('data.counts.workflows', 0)->assertJsonPath('data.credits.window_credits', 130)->assertJsonPath('data.credits.limit_this_period', 100)
        ->assertJsonCount(4, 'data.recent_runs');
});
