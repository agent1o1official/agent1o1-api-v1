<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Workspaces\Role;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Message as RuntimeMessage;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\OrbToolbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\ToolNameResolver;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
});

/** Get the names of Orb's own tools for the member's latest turn. */
function orbToolNames(): array
{
    return array_map(ToolNameResolver::resolve(...), resolve(OrbToolbox::class)->tools(Turn::query()->with('session')->latest()->latest('id')->firstOrFail()));
}

it('searches the member\'s past chats while they allow it, and drops the tool when they turn it off', function (): void {
    $this->getJson("{$this->base}/settings/privacy")->assertOk()->assertJsonPath('data.privacy.chat_search_enabled', true)->assertJsonPath('data.privacy.style_learning', null);
    RuntimeAgent::fake(['Noted the lease date.', new ToolCall('c1', 'search_chats', ['query' => 'lease renewal']), 'Your lease renewal is on 3 March.']);

    $topic = $this->postJson("{$this->base}/threads", ['title' => 'Home'])->json('data.thread.id');
    $this->postJson("{$this->base}/messages", ['text' => 'My lease renewal is on 3 March', 'topic_id' => $topic])->assertCreated();
    $this->postJson("{$this->base}/messages", ['text' => 'When is my lease renewal?'])->assertCreated();

    expect(json_encode(RuntimeMessage::query()->whereNotNull('tool_results')->pluck('tool_results')))->toContain('My lease renewal is on 3 March')
        ->and(orbToolNames())->toContain('search_chats');

    $this->patchJson("{$this->base}/settings/privacy", ['chat_search_enabled' => false, 'style_learning' => false])->assertOk()->assertJsonPath('data.privacy.chat_search_enabled', false)->assertJsonPath('data.privacy.style_learning', false);
    expect(orbToolNames())->not->toContain('search_chats');
});

it('deletes all the member\'s chats on confirmation, keeping their tasks and other members\' chats', function (): void {
    RuntimeAgent::fake(['Hi.', 'Hello.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Hello'])->assertCreated();
    $task = Task::query()->findOrFail($this->postJson("{$this->base}/tasks", ['title' => 'Taxes'])->json('data.task.id'));
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->postJson("{$this->base}/messages", ['text' => 'Mine'])->assertCreated();
    Passport::actingAs($this->workspace->owner);

    $this->deleteJson("{$this->base}/history")->assertUnprocessable();
    $this->deleteJson("{$this->base}/history", ['confirm' => true])->assertOk()->assertJsonPath('data.deleted_chats', 2);

    expect(Thread::query()->where('user_id', $this->workspace->owner_id)->count())->toBe(0)
        ->and(Thread::query()->where('user_id', $member->id)->count())->toBe(1)
        ->and(Session::query()->where('user_id', $this->workspace->owner_id)->count())->toBe(0)
        ->and($task->refresh()->thread_id)->toBeNull();
});

it('shows what Orb remembers about the member, forgets one thing, and resets it all on confirmation', function (): void {
    $scope = "orb:{$this->workspace->id}";
    $own = Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => $scope, 'user_id' => $this->workspace->owner_id, 'key' => 'preferred_name', 'value' => 'Jay', 'type' => 'fact']);
    Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => $scope, 'user_id' => $this->workspace->owner_id, 'key' => 'city', 'value' => 'Pune', 'type' => 'fact']);
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    $theirs = Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => $scope, 'user_id' => $member->id, 'key' => 'team', 'value' => 'Sales', 'type' => 'fact']);

    $this->getJson("{$this->base}/memories")->assertOk()->assertJsonCount(2, 'data.memories');
    $this->deleteJson("{$this->base}/memories/{$theirs->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/memories/{$own->id}")->assertNoContent();

    $this->deleteJson("{$this->base}/memories")->assertUnprocessable();
    $this->deleteJson("{$this->base}/memories", ['confirm' => true])->assertOk()->assertJsonPath('data.forgotten', 1);
    expect(Memory::query()->count())->toBe(1)->and(Memory::query()->sole()->user_id)->toBe($member->id);
});
