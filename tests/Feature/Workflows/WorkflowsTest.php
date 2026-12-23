<?php

declare(strict_types=1);

use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Role;
use App\Events\Workflows\WorkflowPublished;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Runs\Run;
use App\Models\Workflows\Folder;
use App\Models\Workflows\Tag;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Create a workflow through the API and get it. */
function workflowNamed(object $test, string $name, array $extra = []): Workflow
{
    return Workflow::query()->findOrFail($test->postJson("{$test->base}/workflows", ['name' => $name, ...$extra])->assertCreated()->json('data.workflow.id'));
}

/** A two-step graph: an RSS read feeding a second one. */
function feedGraph(string $url = 'https://example.com/feed'): array
{
    return [
        'nodes' => [
            ['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => $url], 'position' => ['x' => 0, 'y' => 0]],
            ['key' => 'again', 'type' => 'rss_read', 'config' => ['url' => '{{ nodes.read.feed.link }}'], 'position' => ['x' => 200, 'y' => 0]],
        ],
        'edges' => [['from' => 'read', 'to' => 'again'], ['from' => 'read', 'to' => 'again']],
    ];
}

it('lists, filters, stars, tags, files, duplicates and trashes workflows within the plan', function (): void {
    $folder = $this->postJson("{$this->base}/folders", ['name' => 'Sales', 'type' => 'workflow'])->assertCreated()->json('data.folder.id');
    $tag = $this->postJson("{$this->base}/tags", ['name' => 'Leads', 'color' => '#ff0000'])->assertCreated()->json('data.tag.id');
    $this->postJson("{$this->base}/tags", ['name' => 'Leads'])->assertJsonValidationErrors('name');

    $inbox = workflowNamed($this, 'Inbox triage', ['folder_id' => $folder]);
    $report = workflowNamed($this, 'Weekly report');
    Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'hidden', 'slug' => "loop-{$report->id}-x", 'is_internal' => true]);
    Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $report->id, 'workflow_id' => $report->id, 'status' => RunStatus::Completed, 'finished_at' => now()]);

    $this->putJson("{$this->base}/workflows/{$inbox->id}/tags", ['tag_ids' => [$tag]])->assertOk()->assertJsonPath('data.workflow.tags.0.name', 'Leads');
    $this->patchJson("{$this->base}/workflows/{$report->id}/favorite", ['is_favorite' => true])->assertOk();
    $this->putJson("{$this->base}/workflows/{$inbox->id}/graph", feedGraph())->assertOk();

    $this->getJson("{$this->base}/workflows?search=leads")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.node_types', ['rss_read']);
    $this->getJson("{$this->base}/workflows?search=%25")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}/workflows?favorites=1")->assertJsonPath('data.0.id', $report->id)->assertJsonPath('data.0.is_favorite', true);
    $this->getJson("{$this->base}/workflows?sort=last_run")->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $report->id);
    $this->getJson("{$this->base}/workflows/summary")->assertOk()->assertJson(['data' => ['total' => 2, 'published' => 0, 'favorites' => 1]]);
    $this->getJson("{$this->base}/folders")->assertJsonPath('data.0.workflow_count', 1);
    $this->postJson("{$this->base}/folders/move-workflows", ['workflow_ids' => [$report->id], 'folder_id' => $folder])->assertOk();
    expect($report->refresh()->folder_id)->toBe($folder);

    $copy = $this->postJson("{$this->base}/workflows/{$inbox->id}/duplicate")->assertCreated()->assertJsonPath('data.workflow.name', 'Inbox triage (copy)')->assertJsonCount(2, 'data.workflow.nodes')->assertJsonCount(1, 'data.workflow.edges')->json('data.workflow.id');

    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['workflows' => 3]]);
    $this->postJson("{$this->base}/workflows", ['name' => 'One too many'])->assertStatus(402);

    $this->deleteJson("{$this->base}/workflows/{$copy}")->assertNoContent();
    $this->getJson("{$this->base}/workflows/trash")->assertJsonCount(1, 'data');
    workflowNamed($this, 'Takes the slot');
    $this->postJson("{$this->base}/workflows/{$copy}/restore")->assertStatus(402);
    $this->deleteJson("{$this->base}/workflows/{$copy}/force")->assertNoContent();

    expect(Workflow::query()->withTrashed()->find($copy))->toBeNull();

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->getJson("{$this->base}/workflows")->assertOk();
    $this->postJson("{$this->base}/workflows", ['name' => 'Nope'])->assertForbidden();
});

it('saves the draft by step key, refuses a stale copy, and publishes only a valid graph', function (): void {
    Event::fake([WorkflowPublished::class]);
    $workflow = workflowNamed($this, 'Feed');
    $url = "{$this->base}/workflows/{$workflow->id}";

    $this->putJson("{$url}/graph", ['nodes' => [['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => 42]]], 'edges' => []])
        ->assertUnprocessable()->assertJsonPath('errors.issues.0.node_key', 'read')->assertJsonPath('errors.issues.0.field', 'url');
    $this->putJson("{$url}/graph", ['nodes' => [['key' => 'a', 'type' => 'rss_read'], ['key' => 'a', 'type' => 'rss_read']], 'edges' => []])->assertUnprocessable();

    $this->putJson("{$url}/graph", ['nodes' => [['key' => 'read', 'type' => 'rss_read', 'config' => []]], 'edges' => []])->assertOk()->assertJsonPath('data.workflow.graph_version', 1);
    $readId = $workflow->nodes()->sole()->id;

    $this->postJson("{$url}/versions")->assertUnprocessable()->assertJsonPath('errors.issues.0.field', 'url');

    $this->putJson("{$url}/graph", [...feedGraph(), 'base_version' => 1])->assertOk()->assertJsonPath('data.workflow.graph_version', 2);
    $this->putJson("{$url}/graph", [...feedGraph(), 'base_version' => 1])->assertStatus(409)->assertJsonPath('errors.graph_version', 2);

    expect($workflow->nodes()->where('key', 'read')->sole()->id)->toBe($readId);

    $this->postJson("{$url}/nodes/{$readId}/pin", ['data' => ['items' => [1]]])->assertOk()->assertJsonPath('data.node.pinned_data', ['items' => [1]]);

    $loop = feedGraph();
    $loop['edges'][] = ['from' => 'again', 'to' => 'read'];
    $this->putJson("{$url}/graph", $loop)->assertOk();
    $this->postJson("{$url}/versions")->assertUnprocessable()->assertJsonPath('errors.graph.0', 'The graph contains a cycle.');

    $this->putJson("{$url}/graph", feedGraph())->assertOk();
    $this->postJson("{$url}/versions", ['notes' => 'First'])->assertCreated()
        ->assertJsonPath('data.version.version', 1)
        ->assertJsonPath('data.workflow.status', 'published')
        ->assertJsonPath('data.workflow.has_unpublished_changes', false);
    Event::assertDispatched(WorkflowPublished::class);

    $this->putJson("{$url}/graph", feedGraph('https://example.com/other'))->assertOk();
    $this->postJson("{$url}/versions")->assertCreated()->assertJsonPath('data.version.version', 2);

    $first = $workflow->versions()->where('version', 1)->sole();
    expect($first->graph['nodes'][0])->not->toHaveKey('position')
        ->and($first->graph['nodes'][0]['pinned_data'])->toBe(['items' => [1]]);

    $this->getJson("{$url}/versions")->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.graph');
    $this->getJson("{$url}/versions/{$first->id}")->assertJsonPath('data.version.editor_graph.nodes.0.position', ['x' => 0, 'y' => 0]);
    $this->postJson("{$url}/versions/{$first->id}/restore")->assertOk()->assertJsonPath('data.workflow.has_unpublished_changes', true);

    expect($workflow->nodes()->where('key', 'read')->sole()->config)->toBe(['url' => 'https://example.com/feed']);

    $this->putJson("{$url}/graph", ['nodes' => [['key' => 'read', 'type' => 'csv_parse', 'config' => []]], 'edges' => []])->assertOk();
    expect($workflow->nodes()->sole()->pinned_data)->toBeNull();
});

it('refuses moving a folder inside its own sub-folders', function (): void {
    $parent = Folder::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Parent']);
    $child = Folder::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Child', 'parent_id' => $parent->id]);

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/folders/{$parent->id}", ['parent_id' => $child->id])->assertJsonValidationErrors('parent_id');
});

it('changes a workflow\'s details without touching its steps', function (): void {
    $workflow = workflowNamed($this, 'Weekly report', ['description' => 'Every Monday']);
    $this->putJson("{$this->base}/workflows/{$workflow->id}/graph", feedGraph())->assertOk();

    $this->patchJson("{$this->base}/workflows/{$workflow->id}", ['name' => 'Monthly report', 'description' => null])
        ->assertOk()
        ->assertJsonPath('data.workflow.name', 'Monthly report')
        ->assertJsonPath('data.workflow.description', null);

    expect($workflow->refresh()->only(['name', 'description']))->toBe(['name' => 'Monthly report', 'description' => null])
        ->and($workflow->nodes()->count())->toBe(2);
});

it('changes and deletes a folder, leaving its workflows without one', function (): void {
    $folder = Folder::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sales', 'type' => 'workflow', 'color' => '#ff0000']);
    $workflow = workflowNamed($this, 'Inbox triage', ['folder_id' => $folder->id]);

    $this->patchJson("{$this->base}/folders/{$folder->id}", ['name' => 'Support', 'color' => null])
        ->assertOk()
        ->assertJsonPath('data.folder.name', 'Support')
        ->assertJsonPath('data.folder.color', null);
    $this->deleteJson("{$this->base}/folders/{$folder->id}")->assertNoContent();

    $this->assertModelMissing($folder);
    expect($workflow->refresh()->folder_id)->toBeNull();
});

it('changes and deletes a tag, keeping the workflows it labels', function (): void {
    $tag = Tag::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Leads', 'color' => '#ff0000']);
    $workflow = workflowNamed($this, 'Inbox triage');
    $workflow->tags()->attach($tag);

    $this->patchJson("{$this->base}/tags/{$tag->id}", ['name' => 'Customers'])
        ->assertOk()
        ->assertJsonPath('data.tag.name', 'Customers')
        ->assertJsonPath('data.tag.color', '#ff0000');
    $this->deleteJson("{$this->base}/tags/{$tag->id}")->assertNoContent();

    $this->assertModelMissing($tag);
    expect($workflow->refresh()->tags()->count())->toBe(0);
});

it('answers 404 for another workspace\'s folder, tag or workflow, and changes nothing', function (): void {
    $other = Workspace::factory()->create();
    $folder = Folder::query()->create(['workspace_id' => $other->id, 'name' => 'Theirs', 'type' => 'workflow']);
    $tag = Tag::query()->create(['workspace_id' => $other->id, 'name' => 'Theirs']);
    $workflow = Workflow::query()->create(['workspace_id' => $other->id, 'name' => 'Theirs', 'slug' => 'theirs']);

    foreach (["folders/{$folder->id}", "tags/{$tag->id}", "workflows/{$workflow->id}"] as $path) {
        $this->patchJson("{$this->base}/{$path}", ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson("{$this->base}/{$path}")->assertNotFound();
    }

    expect([$folder->refresh()->name, $tag->refresh()->name, $workflow->refresh()->name])->toBe(['Theirs', 'Theirs', 'Theirs']);
});
