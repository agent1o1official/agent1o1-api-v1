<?php

declare(strict_types=1);

use App\Actions\Artifacts\StoreArtifact;
use App\Enums\Agents\ConversationSource;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentHost;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
    Storage::fake('local');
    $this->member = User::factory()->create();
    $this->workspace = Workspace::factory()->withMember($this->member, Role::Member)->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}/artifacts";
    $this->sales = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sales bot', 'slug' => 'sales-bot', 'icon' => 'star', 'color' => 'lime']);
});

/** Start a member's chat with an agent. */
function fileChat(object $test, Agent $agent, User $user, string $title = 'Quotes'): AgentConversation
{
    $chat = AgentConversation::query()->create(['workspace_id' => $test->workspace->id, 'agent_id' => $agent->id, 'user_id' => $user->id, 'source' => ConversationSource::Test, 'title' => $title]);
    $session = Session::query()->create(['workspace_id' => $test->workspace->id, 'user_id' => $user->id, 'host' => AgentHost::KEY, 'host_id' => $chat->id]);
    $chat->forceFill(['runtime_session_id' => $session->id])->save();

    return $chat;
}

/** Store a file, made in a session when one is given. */
function chatFile(object $test, string $name, ?User $by = null, ?string $sessionId = null): Artifact
{
    return resolve(StoreArtifact::class)->handle($test->workspace, $name, 'text/plain', 'hi', $sessionId === null ? ArtifactOrigin::Uploaded : ArtifactOrigin::Made, $by ?? $test->member, sessionId: $sessionId);
}

it('names the agent and chat a file was made or first sent in, and filters by agent', function (): void {
    $chat = fileChat($this, $this->sales, $this->member);
    $other = fileChat($this, Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Support', 'slug' => 'support']), $this->member);
    $made = chatFile($this, 'made.txt', sessionId: $chat->runtime_session_id);
    $sent = chatFile($this, 'sent.txt');
    chatFile($this, 'loose.txt');
    resolve(TurnLoop::class)->send($chat->runtimeSession, 'Read this', attachments: [$sent->id]);
    resolve(TurnLoop::class)->send($other->runtimeSession, 'You too', attachments: [$sent->id]);
    Passport::actingAs($this->member);

    $files = collect($this->getJson($this->api)->assertOk()->json('data'))->keyBy('filename');
    $agent = ['id' => $this->sales->id, 'name' => 'Sales bot', 'icon' => 'star', 'color' => 'lime'];

    expect($files['made.txt']['agent'])->toBe($agent)
        ->and($files['made.txt']['chat'])->toBe(['id' => $chat->id, 'title' => 'Quotes'])
        ->and($files['sent.txt']['agent'])->toBe($agent)
        ->and($files['loose.txt'])->toMatchArray(['agent' => null, 'chat' => null]);
    expect($this->getJson("{$this->api}?agent_id={$this->sales->id}")->assertOk()->json('data.*.filename'))->toEqualCanonicalizing(['made.txt', 'sent.txt']);
    $this->getJson("{$this->api}?agent_id=nope")->assertJsonValidationErrors('agent_id');
    $this->getJson("{$this->api}/{$made->id}")->assertJsonPath('data.artifact.chat.id', $chat->id);
});

it('names the agent but not the chat to a member who can\'t open that chat', function (): void {
    $chat = fileChat($this, $this->sales, $this->workspace->owner, 'Salaries');
    chatFile($this, 'shared.txt', $this->workspace->owner, $chat->runtime_session_id)->update(['access' => 'workspace']);

    Passport::actingAs($this->member);
    $this->getJson($this->api)->assertJsonPath('data.0.agent.name', 'Sales bot')->assertJsonPath('data.0.chat', null)->assertDontSee('Salaries');

    Passport::actingAs($this->workspace->owner);
    $this->getJson($this->api)->assertJsonPath('data.0.chat.title', 'Salaries');
});

it('credits a file made by a helping agent to that agent, in the chat that asked for it', function (): void {
    $chat = fileChat($this, $this->sales, $this->member);
    $writer = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Writer', 'slug' => 'writer']);
    $task = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->member->id, 'host' => AgentHost::KEY, 'host_id' => $writer->id, 'parent_session_id' => $chat->runtime_session_id]);
    chatFile($this, 'draft.txt', sessionId: $task->id);
    Passport::actingAs($this->member);

    $this->getJson("{$this->api}?agent_id={$writer->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.agent.name', 'Writer')->assertJsonPath('data.0.chat.id', $chat->id);
});

it('keeps the agent\'s name but no way into the chat once the agent is deleted', function (): void {
    $chat = fileChat($this, $this->sales, $this->member);
    chatFile($this, 'made.txt', sessionId: $chat->runtime_session_id);
    $this->sales->delete();
    Passport::actingAs($this->member);

    $this->getJson($this->api)->assertJsonPath('data.0.agent.name', 'Sales bot')->assertJsonPath('data.0.chat', null);
});

it('never links a colleague\'s file to the chat of whoever attached it', function (): void {
    $file = chatFile($this, 'theirs.txt', $this->workspace->owner);

    resolve(TurnLoop::class)->send(fileChat($this, $this->sales, $this->member)->runtimeSession, 'See this', attachments: [$file->id]);

    expect($file->fresh()->session_id)->toBeNull();
});
