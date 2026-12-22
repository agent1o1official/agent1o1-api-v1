<?php

declare(strict_types=1);

use App\Actions\Pages\UpdatePage;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Workspaces\Role;
use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Pages\Page;
use App\Models\Pages\PageEvent;
use App\Models\Pages\PageSubmission;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greeter', 'slug' => 'greeter-'.Str::random(4), 'description' => 'Says hello']);
    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'name', 'label' => 'Your name', 'required' => true]],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'greeting', 'value' => 'Hello {{ input.name }}']],
    ], 'edges' => [['from' => 'in', 'to' => 'out']]]);
});

/** Make a page through the API. */
function makePage(object $test): Page
{
    return Page::query()->findOrFail($test->postJson("{$test->api}/pages", ['workflow_id' => $test->workflow->id])->assertCreated()->json('data.page.id'));
}

it('starts a page with a field for each input, a Run button and a block per output, and publishes only a ready page', function (): void {
    $page = makePage($this);
    $blocks = collect(PageSchema::flatten($page->content['blocks']));

    expect($page->name)->toBe('Greeter')
        ->and($blocks->firstWhere('type', 'field')['props']['field_key'] ?? null)->toBe('name')
        ->and($blocks->firstWhere('type', 'output')['props']['output_name'] ?? null)->toBe('greeting')
        ->and($blocks->contains('type', 'submit'))->toBeTrue();

    $this->getJson("{$this->api}/pages/{$page->id}")->assertOk()->assertJsonPath('data.page.issues.0.code', 'workflow_unpublished');
    $this->postJson("{$this->api}/pages/{$page->id}/publication")->assertUnprocessable()->assertJsonPath('errors.problems.0', 'Publish the Playbook first. A page can only run its published version.');

    resolve(PublishWorkflow::class)->handle($this->workflow);
    $this->postJson("{$this->api}/pages/{$page->id}/publication")->assertOk()->assertJsonPath('data.page.is_published', true)->assertJsonPath('data.page.has_unpublished_changes', false);
    $this->getJson("{$this->api}/pages/{$page->id}/versions")->assertOk()->assertJsonPath('data.versions.0.kind', 'published');

    $this->deleteJson("{$this->api}/pages/{$page->id}/publication")->assertOk()->assertJsonPath('data.page.is_published', false);
});

it('saves drafts safely: normalized, refused when edited elsewhere, and sharing outside the workspace only on a plan that allows it', function (): void {
    $page = makePage($this);

    $this->patchJson("{$this->api}/pages/{$page->id}", ['content' => ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'Hi', 'level' => 9]], ['id' => 'c1', 'type' => 'column']]], 'base_revision' => 0])
        ->assertOk()->assertJsonCount(1, 'data.page.content.blocks')->assertJsonPath('data.page.content.blocks.0.props.level', 2)->assertJsonPath('data.page.draft_revision', 1);
    $this->patchJson("{$this->api}/pages/{$page->id}", ['content' => ['blocks' => []], 'base_revision' => 0])->assertConflict();

    $this->patchJson("{$this->api}/pages/{$page->id}", ['access' => 'link'])->assertForbidden();
    $this->patchJson("{$this->api}/pages/{$page->id}", ['name' => 'Say hi', 'max_runs_per_day' => 20])->assertOk()->assertJsonPath('data.page.max_runs_per_day', 20);

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->getJson("{$this->api}/pages/{$page->id}")->assertOk();
    $this->patchJson("{$this->api}/pages/{$page->id}", ['name' => 'Mine'])->assertForbidden();
});

it('keeps versions to restore, a version B to test, copies, a fresh link, and saved sections', function (): void {
    $page = makePage($this);
    $original = $page->content;

    $this->postJson("{$this->api}/pages/{$page->id}/versions", ['label' => 'Before redesign'])->assertCreated()->assertJsonPath('data.version.number', 1);
    $this->patchJson("{$this->api}/pages/{$page->id}", ['content' => ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'New']]]]])->assertOk();
    $this->postJson("{$this->api}/pages/{$page->id}/versions/1/restore")->assertOk();
    expect($page->refresh()->content)->toEqual($original)->and($page->versions()->count())->toBe(2);
    $owner = $this->workspace->owner;
    $this->getJson("{$this->api}/pages/{$page->id}/versions")->assertOk()->assertJsonPath('data.versions.1.creator', ['id' => $owner->id, 'name' => $owner->name])->assertJsonPath('data.versions.1.has_variant', false);
    $this->getJson("{$this->api}/pages/{$page->id}/versions/2")->assertOk()->assertJsonPath('data.version.kind', 'before_restore')->assertJsonPath('data.version.content.blocks.0.props.text', 'New');

    $this->postJson("{$this->api}/pages/{$page->id}/variant")->assertOk();
    $this->postJson("{$this->api}/pages/{$page->id}/variant")->assertConflict();
    $this->postJson("{$this->api}/pages/{$page->id}/versions")->assertCreated()->assertJsonPath('data.version.has_variant', true);
    $this->patchJson("{$this->api}/pages/{$page->id}", ['variant_content' => ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'Version B']]]]])->assertOk();
    $this->postJson("{$this->api}/pages/{$page->id}/variant/promote")->assertOk()->assertJsonPath('data.page.content.blocks.0.props.text', 'Version B')->assertJsonPath('data.page.variant_content', null);

    $this->postJson("{$this->api}/pages/{$page->id}/duplicate")->assertCreated()->assertJsonPath('data.page.name', 'Greeter (copy)');
    $token = $page->refresh()->public_token;
    expect($this->postJson("{$this->api}/pages/{$page->id}/link")->assertOk()->json('data.page.public_token'))->not->toBe($token);

    $this->postJson("{$this->api}/page-sections", ['name' => 'Bad', 'block' => ['type' => 'column']])->assertUnprocessable();
    $section = $this->postJson("{$this->api}/page-sections", ['name' => 'Hero', 'block' => ['type' => 'heading', 'props' => ['text' => 'Welcome']]])->assertCreated()->assertJsonPath('data.section.block.props.text', 'Welcome')->json('data.section.id');
    $this->patchJson("{$this->api}/page-sections/{$section}", ['name' => 'Big hero'])->assertOk()->assertJsonPath('data.section.name', 'Big hero');
    $this->getJson("{$this->api}/page-sections")->assertOk()->assertJsonCount(1, 'data.sections');
    $this->deleteJson("{$this->api}/page-sections/{$section}")->assertNoContent();

    $this->deleteJson("{$this->api}/pages/{$page->id}")->assertNoContent();
});

it('keeps a page\'s history to those who build pages', function (): void {
    $page = makePage($this);
    $this->postJson("{$this->api}/pages/{$page->id}/versions")->assertCreated();
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer]);
    Passport::actingAs($viewer);

    $this->getJson("{$this->api}/pages/{$page->id}/versions")->assertForbidden();
    $this->getJson("{$this->api}/pages/{$page->id}/versions/1")->assertForbidden();
});

it('keeps saved sections to those who build pages', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer]);
    Passport::actingAs($viewer);

    $this->getJson("{$this->api}/page-sections")->assertForbidden();
});

it('opens a workspace page in the app as members use it, counting the view, and previews the draft for managers', function (): void {
    $page = makePage($this);
    $this->getJson("{$this->api}/pages/{$page->id}/view")->assertNotFound();
    $this->getJson("{$this->api}/pages/{$page->id}/view?draft=1")->assertOk()->assertJsonStructure(['data' => ['view']]);

    resolve(PublishWorkflow::class)->handle($this->workflow);
    $this->postJson("{$this->api}/pages/{$page->id}/publication")->assertOk();
    $this->getJson("{$this->api}/pages/{$page->id}/view")->assertOk()->assertJsonStructure(['data' => ['view']]);
    expect(PageEvent::query()->count())->toBe(1);

    $page->update(['is_enabled' => false]);
    $this->getJson("{$this->api}/pages/{$page->id}/view")->assertNotFound();
});

it('copies a page onto a Playbook in another workspace the member makes pages in, bound to that Playbook', function (): void {
    $page = makePage($this);
    $other = Workspace::factory()->create(['owner_id' => $this->workspace->owner_id]);
    $target = Workflow::query()->create(['workspace_id' => $other->id, 'name' => 'Welcomer', 'slug' => 'welcomer-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($target, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'email', 'label' => 'Email', 'required' => true]],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'welcome', 'value' => 'Hi {{ input.email }}']],
    ], 'edges' => [['from' => 'in', 'to' => 'out']]]);

    $copy = Page::query()->findOrFail($this->postJson("{$this->api}/pages/{$page->id}/clone", ['target_workspace_id' => $other->id, 'workflow_id' => $target->id, 'name' => 'Welcome'])
        ->assertCreated()->assertJsonPath('data.page.name', 'Welcome')->json('data.page.id'));
    $blocks = collect(PageSchema::flatten($copy->content['blocks']));

    expect($copy->workspace_id)->toBe($other->id)
        ->and($copy->workflow_id)->toBe($target->id)
        ->and($blocks->where('type', 'field')->pluck('props.field_key')->all())->toBe(['email']);

    $this->postJson("{$this->api}/pages/{$page->id}/clone", ['target_workspace_id' => $other->id, 'workflow_id' => $this->workflow->id])->assertNotFound();
    $stranger = Workspace::factory()->create();
    $this->postJson("{$this->api}/pages/{$page->id}/clone", ['target_workspace_id' => $stranger->id, 'workflow_id' => $target->id])->assertForbidden();
});

it('counts a member starting a live page in the app', function (): void {
    resolve(PublishWorkflow::class)->handle($this->workflow);
    $page = makePage($this);
    $this->postJson("{$this->api}/pages/{$page->id}/events", ['type' => 'start'])->assertNotFound();
    $this->postJson("{$this->api}/pages/{$page->id}/publication")->assertOk();

    $this->postJson("{$this->api}/pages/{$page->id}/events", ['type' => 'view'])->assertUnprocessable();
    $this->postJson("{$this->api}/pages/{$page->id}/events", ['type' => 'start'])->assertNoContent();

    expect(PageEvent::query()->where('page_id', $page->id)->where('type', PageEvent::START)->count())->toBe(1);
});

it('pages through pages that share one timestamp without skipping any', function (): void {
    $ids = collect(range(1, 51))->map(fn (): string => makePage($this)->id);
    Page::query()->update(['updated_at' => now()]);

    $first = $this->getJson("{$this->api}/pages")->assertOk();
    $second = $this->getJson("{$this->api}/pages?cursor=".$first->json('meta.next_cursor'))->assertOk();
    $seen = [...array_column($first->json('data'), 'id'), ...array_column($second->json('data'), 'id')];

    expect($seen)->toHaveCount(51)->and(collect($seen)->unique()->sort()->values()->all())->toBe($ids->sort()->values()->all());
});

it('refuses a save made from a copy of the page loaded before another save landed', function (): void {
    $page = makePage($this);
    $update = resolve(UpdatePage::class);
    $stale = Page::query()->findOrFail($page->id);
    $update->handle(Page::query()->findOrFail($page->id), ['content' => ['blocks' => []], 'base_revision' => 0]);

    expect(fn () => $update->handle($stale, ['content' => ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'Mine', 'level' => 2]]]], 'base_revision' => 0]))->toThrow(PageChangeRefused::class);
    expect(Page::query()->findOrFail($page->id)->draft_revision)->toBe(1)
        ->and(Page::query()->findOrFail($page->id)->content['blocks'])->toBe([]);
});

it('lists pages with the Playbook each runs, what stops it publishing and how often it was used, not counting tests', function (): void {
    $page = makePage($this);
    $this->postJson("{$this->api}/pages/{$page->id}/variant")->assertOk();
    $this->patchJson("{$this->api}/pages/{$page->id}", ['variant_content' => ['blocks' => []]])->assertOk();
    resolve(PublishWorkflow::class)->handle($this->workflow);
    $used = PageSubmission::query()->forceCreate(['workspace_id' => $this->workspace->id, 'page_id' => $page->id, 'secret_hash' => 'a', 'created_at' => '2026-01-05 10:00:00']);
    PageSubmission::query()->forceCreate(['workspace_id' => $this->workspace->id, 'page_id' => $page->id, 'secret_hash' => 'b', 'is_test' => true, 'created_at' => '2026-01-06 10:00:00']);

    $this->getJson("{$this->api}/pages")->assertOk()
        ->assertJsonPath('data.0.workflow', ['id' => $this->workflow->id, 'name' => 'Greeter', 'is_published' => true, 'is_trashed' => false])
        ->assertJsonPath('data.0.issues', [])
        ->assertJsonPath('data.0.variant_issues.0.code', 'missing_required_field')
        ->assertJsonPath('data.0.runs_count', 1)
        ->assertJsonPath('data.0.last_run_at', $used->created_at?->toJSON());

    $this->workflow->delete();
    $this->getJson("{$this->api}/pages")->assertOk()->assertJsonPath('data.0.workflow.is_trashed', true)->assertJsonPath('data.0.issues.0.code', 'workflow_missing');
});

it('shows one page with its link card, who published it, and whether the plan lets it hide the badge', function (): void {
    resolve(PublishWorkflow::class)->handle($this->workflow);
    $id = $this->postJson("{$this->api}/pages", ['workflow_id' => $this->workflow->id])->assertCreated()->assertJsonPath('data.page.issues', [])->json('data.page.id');
    $this->getJson("{$this->api}/pages/{$id}")->assertOk()
        ->assertJsonPath('data.page.publisher', null)
        ->assertJsonPath('data.page.can_remove_branding', false)
        ->assertJsonPath('data.page.share_preview.title', 'Greeter')
        ->assertJsonPath('data.page.share_preview.site_name', $this->workspace->name);

    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['remove_branding' => true]]);
    $owner = $this->workspace->owner;

    $this->postJson("{$this->api}/pages/{$id}/publication")->assertOk()
        ->assertJsonPath('data.page.publisher', ['id' => $owner->id, 'name' => $owner->name])
        ->assertJsonPath('data.page.can_remove_branding', true);
});
