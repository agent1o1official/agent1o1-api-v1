<?php

declare(strict_types=1);

use App\Actions\Pages\CreatePage;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Ai\Agents\Pages\PageDesignerAgent;
use App\Enums\Workspaces\Role;
use App\Events\Pages\PageActivity;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;
use App\Models\Pages\PageGeneration;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'workflow-builder-assistant', 'display_name' => 'Builder', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greeter', 'slug' => 'greeter-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'name', 'required' => true]],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'greeting', 'value' => 'Hi']],
    ], 'edges' => [['from' => 'in', 'to' => 'out']]]);
    $this->page = resolve(CreatePage::class)->handle($workflow, $this->workspace->owner);
    $this->base = "{$this->api}/pages/{$this->page->id}";
});

it('keeps comment threads on blocks, with replies, edits by their author, and resolving by the author or a page manager', function (): void {
    Event::fake([PageActivity::class]);
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);

    $thread = $this->postJson("{$this->base}/comments", ['body' => 'Is this heading too long?', 'block_id' => 'b_hero'])->assertCreated()->json('data.comment.id');
    Passport::actingAs($viewer);
    $reply = $this->postJson("{$this->base}/comments", ['body' => 'A bit.', 'parent_id' => $thread])->assertCreated()->assertJsonPath('data.comment.block_id', 'b_hero')->json('data.comment.id');

    $this->patchJson("{$this->base}/comments/{$thread}", ['body' => 'Changed'])->assertForbidden();
    $this->patchJson("{$this->base}/comments/{$thread}", ['resolved' => true])->assertForbidden();
    $this->patchJson("{$this->base}/comments/{$reply}", ['resolved' => true])->assertUnprocessable();
    $this->patchJson("{$this->base}/comments/{$reply}", ['body' => 'A little.'])->assertOk();

    Passport::actingAs($this->workspace->owner);
    $this->patchJson("{$this->base}/comments/{$thread}", ['resolved' => true])->assertOk()->assertJsonPath('data.comment.resolved_by.id', $this->workspace->owner_id);
    $this->getJson("{$this->base}/comments")->assertOk()->assertJsonCount(1, 'data.comments')->assertJsonPath('data.comments.0.replies.0.body', 'A little.');

    $this->deleteJson("{$this->base}/comments/{$thread}")->assertNoContent();
    expect(PageComment::query()->count())->toBe(0);
    Event::assertDispatched(PageActivity::class, fn (PageActivity $event): bool => $event->broadcastAs() === 'page.comments' && $event->broadcastOn()[0]->name === "private-workspaces.{$this->workspace->id}.pages.{$this->page->id}");
});

it('designs a page with AI as a proposal bound to the Playbook, and applies it to the draft only when asked', function (): void {
    $theme = $this->page->content['theme'];
    PageDesignerAgent::fake([[
        'theme' => ['accent' => '#ff0000', 'appearance' => 'dark', 'background' => 'plain', 'radius' => 'lg', 'font' => PageSchema::FONTS[0], 'width' => 'wide'],
        'blocks' => [
            ['type' => 'heading', 'props' => ['text' => 'Say hello in seconds', 'level' => 1]],
            ['type' => 'field', 'props' => ['field_key' => 'made_up_input']],
        ],
    ]]);

    $id = $this->postJson("{$this->base}/generations", ['prompt' => 'A friendly landing page'])->assertStatus(202)->json('data.generation.id');

    $generation = PageGeneration::query()->findOrFail($id);
    $blocks = collect(PageSchema::flatten($generation->content['blocks'] ?? []));
    expect($generation->status)->toBe('completed')
        ->and($blocks->firstWhere('type', 'field')['props']['field_key'] ?? null)->toBe('name')
        ->and($blocks->contains('type', 'submit'))->toBeTrue()
        ->and($blocks->firstWhere('type', 'output')['props']['output_name'] ?? null)->toBe('greeting')
        ->and($generation->content['theme'] ?? null)->toEqual($theme)
        ->and($this->page->refresh()->content['blocks'][0]['props']['text'] ?? null)->not->toBe('Say hello in seconds');
    PageDesignerAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'A friendly landing page') && str_contains($prompt->prompt, '"key":"name"'));

    $this->postJson("{$this->base}/generations/{$id}/apply")->assertOk()->assertJsonPath('data.page.content.blocks.0.props.text', 'Say hello in seconds');
    $this->postJson("{$this->base}/generations/{$id}/apply")->assertConflict();
    $this->getJson("{$this->base}/versions")->assertOk()->assertJsonPath('data.versions.0.kind', 'before_generation');

    $this->postJson("{$this->base}/generations", ['prompt' => 'Version B please', 'variant' => 'b'])->assertConflict();
});

it('records a design the AI could not make as failed, leaving the page alone', function (): void {
    config()->set('workflows.builder.model_catalog', 'missing-model');

    $id = $this->postJson("{$this->base}/generations", ['prompt' => 'Anything'])->assertStatus(202)->json('data.generation.id');

    $this->getJson("{$this->base}/generations/{$id}")->assertOk()->assertJsonPath('data.generation.status', 'failed')->assertJsonPath('data.generation.content', null);
    $this->postJson("{$this->base}/generations/{$id}/apply")->assertConflict();
    expect(Page::query()->sole()->draft_revision)->toBe(0);
});
