<?php

declare(strict_types=1);

use App\Actions\Artifacts\StoreArtifact;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Orb\MessageKind;
use App\Enums\Workspaces\Role;
use App\Models\Ai\ModelCatalog;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake(config()->string('artifacts.disk'));
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
    $this->task = Task::query()->findOrFail($this->postJson("{$this->base}/tasks", ['title' => 'Q4 planning'])->json('data.task.id'));
});

it('saves Orb\'s finished work to Orbit, linked to its task and sources, and says so in the task\'s chat', function (): void {
    RuntimeAgent::fake([
        new ToolCall('c1', 'save_work', ['title' => 'Q4 brief', 'kind' => 'brief', 'content' => "# Q4\nGrow revenue.", 'sources' => [['title' => 'Board email', 'url' => 'https://mail.example/1']]]),
        'Your Q4 brief is in Orbit.',
    ]);

    $this->postJson("{$this->base}/messages", ['text' => 'Write the Q4 brief', 'topic_id' => $this->task->thread_id])->assertCreated();

    $artifact = Artifact::query()->sole();
    expect($artifact->kind)->toBe(ArtifactKind::Brief)
        ->and($artifact->origin)->toBe(ArtifactOrigin::Made)
        ->and($artifact->mime_type)->toBe('text/markdown')
        ->and($artifact->subject_id)->toBe($this->task->id)
        ->and($artifact->created_by)->toBe($this->workspace->owner_id)
        ->and($artifact->sources)->toBe([['title' => 'Board email', 'url' => 'https://mail.example/1']])
        ->and($this->task->thread?->messages()->where('kind', MessageKind::Result)->sole()->card['artifact_id'] ?? null)->toBe($artifact->id);

    $this->getJson("{$this->base}/orbit")->assertOk()->assertJsonCount(1, 'data.work')
        ->assertJsonPath('data.work.0.title', 'Q4 brief')
        ->assertJsonPath('data.work.0.task.title', 'Q4 planning');
    $this->getJson("{$this->base}/tasks/{$this->task->id}")->assertOk()->assertJsonPath('data.artifacts.0.id', $artifact->id);
});

it('saves an improved piece as a new version of the same work, never someone else\'s', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'save_work', ['title' => 'Plan', 'kind' => 'sheet', 'content' => "item,cost\nads,100"]), 'Saved.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Make the budget sheet', 'topic_id' => $this->task->thread_id])->assertCreated();
    $first = Artifact::query()->sole();

    RuntimeAgent::fake([new ToolCall('c2', 'save_work', ['title' => 'Plan', 'kind' => 'sheet', 'content' => "item,cost\nads,150", 'replaces' => $first->id]), 'Updated.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Raise ads to 150', 'topic_id' => $this->task->thread_id])->assertCreated();

    $this->getJson("{$this->base}/orbit?kind=sheet")->assertOk()->assertJsonCount(1, 'data.work')->assertJsonPath('data.work.0.version', 2);
    expect(Artifact::query()->where('group_id', $first->group_id)->count())->toBe(2);

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    resolve(StoreArtifact::class)->handle($this->workspace, 'upload.txt', 'text/plain', 'mine', ArtifactOrigin::Uploaded, $this->workspace->owner);
    Passport::actingAs($member);
    RuntimeAgent::fake([new ToolCall('c3', 'save_work', ['title' => 'Steal', 'kind' => 'sheet', 'content' => 'x', 'replaces' => $first->id]), new ToolCall('c4', 'save_work', ['title' => 'Bad', 'kind' => 'poem', 'content' => 'x']), 'Could not.']);
    $this->postJson("{$this->base}/messages", ['text' => 'Edit the plan'])->assertCreated();

    expect(Artifact::query()->where('created_by', $member->id)->count())->toBe(0);
    $this->getJson("{$this->base}/orbit")->assertOk()->assertJsonCount(0, 'data.work');

    Passport::actingAs($this->workspace->owner);
    $this->getJson("{$this->base}/orbit")->assertOk()->assertJsonCount(1, 'data.work');
});
