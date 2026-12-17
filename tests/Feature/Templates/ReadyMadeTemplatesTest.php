<?php

declare(strict_types=1);

use App\Enums\Templates\TemplateType;
use App\Models\Pages\Page;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageSchema;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('template-collections');
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

it('keeps what an admin changed or took off, and puts back what the code owns', function (): void {
    $count = Template::query()->count();
    $edited = Template::query()->where('slug', 'recruiting-sourcer')->sole();
    $description = $edited->description;
    $edited->fill(['name' => 'Talent finder'])->markDirtyAsAdminEdited();
    $edited->save();
    $edited->update(['description' => 'Changed outside the admin panel']);
    Template::query()->where('slug', 'feedback-digest')->sole()->delete();

    syncSetup('template-collections');

    expect(Template::query()->count())->toBe($count - 1)
        ->and($edited->refresh()->name)->toBe('Talent finder')
        ->and($edited->description)->toBe($description)
        ->and(Template::query()->where('type', TemplateType::Agent)->count())->toBe(68)
        ->and(Template::query()->where('type', TemplateType::Workflow)->count())->toBe(56)
        ->and(TemplateCollection::query()->withCount('items')->get()->every(fn (TemplateCollection $collection): bool => $collection->getAttribute('items_count') > 1))->toBeTrue();
});

it('makes a working Playbook, agent or page from every one', function (): void {
    foreach (Template::query()->where('type', '!=', TemplateType::Page)->get() as $template) {
        $made = $this->postJson("{$this->api}/templates/{$template->id}/use")->assertCreated()->json('data.made');

        if ($made['type'] === 'workflow') {
            $graph = Workflow::query()->findOrFail($made['id'])->draftGraph();
            $issues = resolve(GraphValidator::class)->issues($graph['nodes'], $graph['edges'], $this->workspace->id);
            expect(GraphValidator::texts($issues))->toBe([], $template->slug);
        }
    }

    $workflow = Workflow::query()->where('workspace_id', $this->workspace->id)->has('nodes', '>', 3)->firstOrFail();

    foreach (Template::query()->where('type', TemplateType::Page)->get() as $template) {
        $id = $this->postJson("{$this->api}/templates/{$template->id}/use", ['workflow_id' => $workflow->id])->assertCreated()->json('data.made.id');
        $page = Page::query()->findOrFail($id);
        $problems = collect(resolve(PageSchema::class)->issues($page->content, $workflow))->where('severity', 'error')->pluck('code')->reject(fn (string $code): bool => $code === 'workflow_unpublished');
        expect($problems->all())->toBe([], $template->slug);
    }
});

it('sets up a whole collection in one go', function (): void {
    $collection = TemplateCollection::query()->where('slug', 'sales-starter-kit')->sole();

    $this->postJson("{$this->api}/template-collections/{$collection->id}/use")->assertCreated()->assertJsonCount(7, 'data.made')->assertJsonCount(0, 'data.skipped');
});
