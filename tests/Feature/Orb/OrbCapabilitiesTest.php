<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Orb\ThreadKind;
use App\Enums\Pages\PageAccess;
use App\Enums\Workspaces\Role;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Thread;
use App\Models\Pages\Page;
use App\Models\Runs\Run;
use App\Models\Runtime\Message as RuntimeMessage;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall as ToolCallRecord;
use App\Models\Skills\Skill;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\AppCapabilities;
use App\Services\Orb\OrbHost;
use App\Services\Pages\PageTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('connectors');
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.default_for_embeddings', 'openai');
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->teammate = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $this->teammate->id, 'role' => Role::Member, 'joined_at' => now()]);
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
});

/** Connect an app account in the workspace, someone's own or shared with the team. */
function orbAccount(Workspace $workspace, string $app, ?User $owner, string $token): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => Connector::query()->where('key', $app)->sole()->id,
        'created_by' => $owner?->id,
        'scope' => $owner instanceof User ? ConnectorCredentialScope::Personal : ConnectorCredentialScope::Team,
        'name' => "{$app} account",
        'data' => ['access_token' => $token],
    ]);
}

it('acts in the member\'s connected apps through their own or the team\'s account, never a teammate\'s', function (): void {
    $own = orbAccount($this->workspace, 'gmail', $this->workspace->owner, 'own-token');
    $theirs = orbAccount($this->workspace, 'gmail', $this->teammate, 'their-token');
    orbAccount($this->workspace, 'slack', $this->teammate, 'their-slack');
    $team = orbAccount($this->workspace, 'github', null, 'team-token');
    Http::fake(['gmail.googleapis.com/*' => Http::response(['emailAddress' => 'owner@example.com', 'messagesTotal' => 3])]);

    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'orb']);
    $bindings = collect(resolve(AppCapabilities::class)->bindings($session));
    expect($bindings->firstWhere('type', 'gmail_get_profile')?->config)->toBe(['credential_id' => $own->id])
        ->and($bindings->first(fn ($binding): bool => str_starts_with($binding->type, 'github_'))?->config)->toBe(['credential_id' => $team->id])
        ->and($bindings->contains(fn ($binding): bool => str_starts_with($binding->type, 'slack_')))->toBeFalse();

    RuntimeAgent::fake([
        new ToolCall('call_0', 'find_actions', ['query' => 'gmail profile, send email']),
        new ToolCall('call_1', 'gmail_get_profile', ['credential_id' => $theirs->id]),
        new ToolCall('call_2', 'gmail_send_email', ['to' => 'ana@example.com', 'subject' => 'Hi', 'body' => 'Hello']),
        'You have 3 messages; the email to Ana is waiting for you.',
    ]);
    $this->postJson("{$this->base}/messages", ['text' => 'How is my inbox? Then email Ana.'])->assertCreated();

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'users/me/profile') && $request->hasHeader('Authorization', 'Bearer own-token'));
    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer their-token') || str_contains($request->url(), 'messages/send'));
    expect(Approval::query()->sole()->payload['tool'] ?? null)->toBe('gmail_send_email');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'You can act in these connected apps: GitHub, Gmail.'));
});

it('finds and runs a published Playbook as the member once they allow it, and checks on the run', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greet', 'slug' => 'greet-'.Str::random(6), 'description' => 'Says hello']);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'hello', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => ' {{ input.name }} ']]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);

    RuntimeAgent::fake([
        new ToolCall('call_1', 'list_playbooks', ['search' => 'Gre']),
        new ToolCall('call_2', 'run_playbook', ['playbook_id' => $workflow->id, 'input_json' => '{"name": "Sam"}']),
        'Greet is waiting for your go-ahead.',
        'Started it.',
    ]);
    $this->postJson("{$this->base}/messages", ['text' => 'Run the greeting for Sam'])->assertCreated();

    $approval = Approval::query()->sole();
    expect($approval->title)->toBe('Run the Playbook "Greet"')->and($approval->content_preview)->toContain('"name": "Sam"')->and($approval->destination)->toBe("Greet ({$workflow->id})")->and(Run::query()->count())->toBe(0);

    $this->postJson("{$this->base}/decisions/{$approval->id}/allow")->assertOk();

    $run = Run::query()->sole();
    expect($run->runnable_id)->toBe($workflow->id)->and($run->input)->toBe(['name' => 'Sam'])->and($run->triggered_by)->toBe($this->workspace->owner_id);

    RuntimeAgent::fake([new ToolCall('call_3', 'check_playbook_run', ['run_id' => $run->id]), 'It finished.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Did it finish?'])->assertCreated();
    expect(json_encode(RuntimeMessage::query()->whereNotNull('tool_results')->get()->pluck('tool_results')))->toContain('Status: completed');
});

it('keeps notes in the member\'s own knowledge without asking and finds them again', function (): void {
    Http::fake(['api.openai.com/v1/embeddings' => fn ($request) => Http::response([
        'object' => 'list',
        'data' => array_map(fn (int $index): array => ['object' => 'embedding', 'index' => $index, 'embedding' => [0.1, 0.2, 0.3]], array_keys((array) $request['input'])),
        'model' => 'text-embedding-3-small',
        'usage' => ['prompt_tokens' => 10, 'total_tokens' => 10],
    ])]);
    RuntimeAgent::fake([
        new ToolCall('call_1', 'save_to_knowledge', ['title' => 'Wifi', 'text' => 'The office wifi password hint is the founding year.']),
        new ToolCall('call_2', 'search_knowledge', ['query' => 'office wifi']),
        'Saved, and I can find it.',
    ]);

    $this->postJson("{$this->base}/messages", ['text' => 'Keep this: the office wifi password hint is the founding year'])->assertCreated();

    expect(Approval::query()->count())->toBe(0)
        ->and(Thread::query()->where('kind', ThreadKind::Main)->sole()->messages()->where('role', 'orb')->value('content'))->toBe('Saved, and I can find it.');
    $this->assertDatabaseHas('document_embeddings', ['source' => 'Wifi', 'collection' => 'orb', 'owner_id' => $this->workspace->owner_id]);
});

it('lists the member\'s skills and topics, loads a skill, and posts in a topic from the main thread', function (): void {
    Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Weekly report', 'slug' => 'weekly-report', 'description' => 'How we write it', 'instructions' => 'Lead with numbers.', 'is_shared' => true]);
    Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->teammate->id, 'name' => 'Private', 'slug' => 'private-skill', 'instructions' => 'Secret.', 'is_shared' => false]);
    $topic = $this->postJson("{$this->base}/threads", ['title' => 'Hiring'])->json('data.thread.id');

    RuntimeAgent::fake([
        new ToolCall('call_1', 'use_skill', ['slug' => 'private-skill']),
        new ToolCall('call_2', 'use_skill', ['slug' => 'weekly-report']),
        new ToolCall('call_3', 'post_to_topic', ['topic_id' => $topic, 'text' => 'The designer role is posted.']),
        'Done.',
    ]);
    $this->postJson("{$this->base}/messages", ['text' => 'Write the weekly report and note the hiring update'])->assertCreated();

    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), '- weekly-report: Weekly report (How we write it)')
        && ! str_contains($prompt->agent->instructions(), 'private-skill')
        && str_contains($prompt->agent->instructions(), "[{$topic}] Hiring"));
    expect(Thread::query()->findOrFail($topic)->messages()->sole()->content)->toBe('The designer role is posted.');
});

it('makes and publishes a page for a Playbook, and asks before sharing it outside the workspace', function (): void {
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['public_pages' => true]]);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greet', 'slug' => 'greet-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'name', 'label' => 'Your name', 'required' => true]],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'greeting', 'value' => 'Hello {{ input.name }}']],
    ], 'edges' => [['from' => 'in', 'to' => 'out']]]);
    resolve(PublishWorkflow::class)->handle($workflow);

    RuntimeAgent::fake([new ToolCall('call_1', 'make_page', ['playbook_id' => $workflow->id, 'name' => 'Say hello']), 'Made it.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Make a page for the greeting'])->assertCreated();
    $page = Page::query()->sole();

    RuntimeAgent::fake([new ToolCall('call_2', 'publish_page', ['page_id' => $page->id]), new ToolCall('call_3', 'list_pages', []), 'It is live for the team.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Publish it for the team'])->assertCreated();
    expect($page->refresh()->isPublished())->toBeTrue()
        ->and($page->access)->toBe(PageAccess::Workspace)
        ->and(Approval::query()->count())->toBe(0)
        ->and(ToolCallRecord::query()->where('tool_call_id', 'call_3')->value('result'))->toContain("[{$page->id}] Say hello · Playbook: Greet · live · workspace members");

    RuntimeAgent::fake([new ToolCall('call_4', 'publish_page', ['page_id' => $page->id, 'share' => 'link']), 'Waiting for you.', 'Shared.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Share it with anyone'])->assertCreated();
    $approval = Approval::query()->sole();
    expect($approval->destination)->toBe($page->publicUrl())->and($page->refresh()->access)->toBe(PageAccess::Workspace);

    $this->postJson("{$this->base}/decisions/{$approval->id}/allow")->assertOk();

    expect($page->refresh()->access)->toBe(PageAccess::Link)
        ->and(ToolCallRecord::query()->where('tool_call_id', 'call_4')->value('result'))->toContain("Anyone with the link can use it: {$page->publicUrl()}");
});

it('offers the page tools to Orb as far as the member\'s role reaches, and never to an agent', function (): void {
    $toolsFor = function (string $host, User $user): array {
        $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'host' => $host]);
        $message = $session->messages()->create(['role' => 'user', 'content' => 'hi']);
        $turn = $session->turns()->create(['user_message_id' => $message->id, 'status' => 'completed']);

        return array_map(fn (Tool $tool): string => (string) $tool->name(), resolve(PageTools::class)->tools($turn));
    };
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);

    expect($toolsFor(OrbHost::KEY, $this->workspace->owner))->toBe(['list_pages', 'make_page', 'publish_page'])
        ->and($toolsFor(OrbHost::KEY, $viewer))->toBe(['list_pages'])
        ->and($toolsFor('agent', $this->workspace->owner))->toBe([]);
});
