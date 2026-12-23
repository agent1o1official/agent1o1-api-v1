<?php

declare(strict_types=1);

use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Pages\Page;
use App\Models\Skills\Skill;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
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
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Lead intake', 'slug' => 'lead-'.Str::random(4), 'description' => 'Takes leads']);
    resolve(ReplaceWorkflowGraph::class)->handle($this->workflow, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'email', 'required' => true]],
        ['key' => 'send', 'type' => 'gmail_send_email', 'config' => ['credential_id' => (string) Str::uuid(), 'to' => '{{ input.email }}', 'subject' => 'Hi', 'body' => 'Thanks']],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'status', 'value' => 'sent']],
    ], 'edges' => [['from' => 'in', 'to' => 'send'], ['from' => 'send', 'to' => 'out']]]);
});

it('saves a Playbook as a template without its accounts, lists it beside the platform\'s, and makes a new Playbook from it', function (): void {
    $id = $this->postJson("{$this->api}/workflows/{$this->workflow->id}/template", ['category' => 'sales'])->assertCreated()->assertJsonPath('data.template.type', 'workflow')->json('data.template.id');
    $template = Template::query()->findOrFail($id);
    expect(json_encode($template->content))->not->toContain('credential_id')->toContain('gmail_send_email');

    $platform = Template::query()->create(['type' => 'workflow', 'name' => 'Platform starter', 'slug' => 'platform-starter', 'content' => ['graph' => ['nodes' => [], 'edges' => []]], 'is_featured' => true]);
    $other = Workspace::factory()->create();
    Template::query()->create(['workspace_id' => $other->id, 'type' => 'workflow', 'name' => 'Theirs', 'slug' => 'theirs', 'content' => []]);

    $this->getJson("{$this->api}/templates")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Platform starter')->assertJsonPath('data.0.is_platform', true);
    $this->getJson("{$this->api}/templates?mine=1&category=sales")->assertOk()->assertJsonCount(1, 'data');

    $made = $this->postJson("{$this->api}/templates/{$id}/use", ['name' => 'Lead intake 2'])->assertCreated()->assertJsonPath('data.made.type', 'workflow')->json('data.made.id');
    $copy = Workflow::query()->findOrFail($made);
    expect(collect($copy->editorGraph()['nodes'])->pluck('key')->all())->toEqualCanonicalizing(['in', 'send', 'out'])
        ->and($copy->name)->toBe('Lead intake 2')
        ->and($template->refresh()->usage_count)->toBe(1);

    $this->patchJson("{$this->api}/templates/{$platform->id}", ['name' => 'Mine now'])->assertNotFound();
    $this->deleteJson("{$this->api}/templates/{$platform->id}")->assertNotFound();
    $this->patchJson("{$this->api}/templates/{$id}", ['description' => 'Updated'])->assertOk()->assertJsonPath('data.template.description', 'Updated');

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->getJson("{$this->api}/templates/{$id}")->assertOk();
    $this->postJson("{$this->api}/templates/{$id}/use")->assertForbidden();
});

it('makes an agent from a template keeping only what exists in the new workspace', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Tone', 'slug' => 'tone', 'instructions' => 'Be kind.']);
    $agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Closer', 'instructions' => 'Close deals.', 'autonomy' => 'autopilot'])->json('data.agent.id'));
    foreach ([['kind' => 'knowledge', 'ref' => 'pricing'], ['kind' => 'skill', 'ref' => $skill->id], ['kind' => 'playbook', 'ref' => $this->workflow->id], ['kind' => 'node', 'ref' => 'gmail_send_email', 'exposed_fields' => ['to']]] as $tool) {
        $this->postJson("{$this->api}/agents/{$agent->id}/tools", $tool)->assertCreated();
    }
    $id = $this->postJson("{$this->api}/agents/{$agent->id}/template")->assertCreated()->json('data.template.id');
    Template::query()->whereKey($id)->update(['workspace_id' => null]);

    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $made = $this->postJson("/api/v1/workspaces/{$other->id}/templates/{$id}/use")->assertCreated()->json('data.made.id');

    $copy = Agent::query()->with('tools')->findOrFail($made);
    expect($copy->workspace_id)->toBe($other->id)
        ->and($copy->instructions)->toBe('Close deals.')
        ->and($copy->autonomy->value)->toBe('autopilot')
        ->and($copy->isPublished())->toBeFalse()
        ->and($copy->tools->pluck('kind')->map->value->all())->toEqualCanonicalizing(['knowledge', 'node']);
});

it('writes Playbook and agent templates from scratch without private settings, and makes things from them', function (): void {
    $graph = ['nodes' => [['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'email']], ['key' => 'send', 'type' => 'gmail_send_email', 'config' => ['credential_id' => (string) Str::uuid(), 'to' => '{{ input.email }}']]], 'edges' => [['from' => 'in', 'to' => 'send']]];
    $playbook = $this->postJson("{$this->api}/templates", ['type' => 'workflow', 'name' => 'Welcome mail', 'category' => 'sales', 'content' => ['graph' => $graph]])
        ->assertCreated()->assertJsonPath('data.template.type', 'workflow')->json('data.template.id');
    expect(json_encode(Template::query()->findOrFail($playbook)->content))->not->toContain('credential_id');
    $made = $this->postJson("{$this->api}/templates/{$playbook}/use")->assertCreated()->json('data.made.id');
    expect(collect(Workflow::query()->findOrFail($made)->editorGraph()['nodes'])->pluck('key')->all())->toEqualCanonicalizing(['in', 'send']);

    $agent = $this->postJson("{$this->api}/templates", ['type' => 'agent', 'name' => 'Greeter', 'content' => ['instructions' => 'Say hello.', 'autonomy' => 'ask', 'tools' => [['kind' => 'knowledge', 'ref' => 'faq']]]])->assertCreated()->json('data.template.id');
    $made = $this->postJson("{$this->api}/templates/{$agent}/use")->assertCreated()->json('data.made.id');
    expect(Agent::query()->findOrFail($made)->instructions)->toBe('Say hello.');

    $this->postJson("{$this->api}/templates", ['type' => 'workflow', 'name' => 'Broken', 'content' => ['instructions' => 'x']])->assertJsonValidationErrors(['content.graph', 'content.instructions']);
    $this->postJson("{$this->api}/templates", ['type' => 'page', 'name' => 'Page', 'content' => []])->assertJsonValidationErrors('type');
});

it('lists templates with their content only when asked', function (): void {
    Template::query()->create(['type' => 'page', 'name' => 'Signup form', 'slug' => 'signup-form', 'content' => ['blocks' => [['type' => 'heading']]]]);

    $this->getJson("{$this->api}/templates")->assertOk()->assertJsonMissingPath('data.0.content');
    $this->getJson("{$this->api}/templates?type=page&with_content=1")->assertOk()->assertJsonPath('data.0.content.blocks.0.type', 'heading');
});

it('keeps an agent\'s look on the template saved from it unless another is given', function (): void {
    $agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Closer', 'icon' => 'bot', 'color' => '#6366F1'])->json('data.agent.id'));

    $this->postJson("{$this->api}/agents/{$agent->id}/template")->assertCreated()->assertJsonPath('data.template.icon', 'bot')->assertJsonPath('data.template.color', '#6366F1');
    $this->postJson("{$this->api}/agents/{$agent->id}/template", ['color' => '#EF4444'])->assertCreated()->assertJsonPath('data.template.color', '#EF4444');
});

it('makes a page from a template wired to the Playbook it runs', function (): void {
    $page = Page::query()->findOrFail($this->postJson("{$this->api}/pages", ['workflow_id' => $this->workflow->id])->json('data.page.id'));
    $id = $this->postJson("{$this->api}/pages/{$page->id}/template", ['name' => 'Lead form'])->assertCreated()->assertJsonPath('data.template.name', 'Lead form')->json('data.template.id');

    $this->postJson("{$this->api}/templates/{$id}/use")->assertUnprocessable();
    $made = $this->postJson("{$this->api}/templates/{$id}/use", ['workflow_id' => $this->workflow->id, 'name' => 'Leads'])->assertCreated()->json('data.made.id');

    $copy = Page::query()->findOrFail($made);
    expect($copy->name)->toBe('Leads')->and(collect(PageSchema::flatten($copy->content['blocks']))->firstWhere('type', 'field')['props']['field_key'] ?? null)->toBe('email');
});

it('collects templates, keeps their order, and makes them all at once with pages wired to the collection\'s Playbook', function (): void {
    $flow = $this->postJson("{$this->api}/workflows/{$this->workflow->id}/template")->json('data.template.id');
    $page = Page::query()->findOrFail($this->postJson("{$this->api}/pages", ['workflow_id' => $this->workflow->id])->json('data.page.id'));
    $form = $this->postJson("{$this->api}/pages/{$page->id}/template")->json('data.template.id');

    $collection = $this->postJson("{$this->api}/template-collections", ['name' => 'Sales starter'])->assertCreated()->json('data.collection.id');
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $form])->assertCreated();
    $items = $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $flow])->assertCreated()->json('data.collection.items');
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $flow])->assertUnprocessable();
    $this->putJson("{$this->api}/template-collections/{$collection}/items", ['item_ids' => [$items[1]['id'], $items[0]['id']]])->assertOk()->assertJsonPath('data.collection.items.0.template.type', 'workflow');

    $result = $this->postJson("{$this->api}/template-collections/{$collection}/use")->assertCreated()->json('data');
    expect(array_column($result['made'], 'type'))->toBe(['workflow', 'page'])->and($result['skipped'])->toBe([]);
    $newFlow = $result['made'][0]['id'];
    expect(Page::query()->findOrFail($result['made'][1]['id'])->workflow_id)->toBe($newFlow);

    $lonely = $this->postJson("{$this->api}/template-collections", ['name' => 'Just a form'])->json('data.collection.id');
    $this->postJson("{$this->api}/template-collections/{$lonely}/items", ['template_id' => $form])->assertCreated();
    $this->postJson("{$this->api}/template-collections/{$lonely}/use")->assertCreated()->assertJsonCount(0, 'data.made')->assertJsonCount(1, 'data.skipped');

    $this->deleteJson("{$this->api}/template-collections/{$lonely}")->assertNoContent();
    expect(Template::query()->whereKey($form)->exists())->toBeTrue();
});

it('puts templates for the member\'s role first, takes several types, a page size and a category search', function (): void {
    foreach ([['Cold email', 'Sales & Outreach', 'workflow'], ['Weekly report', 'Data & Analytics', 'workflow'], ['Closer', 'Sales & Outreach', 'agent'], ['Signup form', 'Forms', 'page']] as [$name, $category, $type]) {
        Template::query()->create(['type' => $type, 'name' => $name, 'slug' => Str::slug($name), 'category' => $category, 'content' => []]);
    }

    $this->getJson("{$this->api}/templates?role=sales&type[]=workflow&type[]=agent")->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.is_recommended', true)
        ->assertJsonPath('data.1.is_recommended', true)
        ->assertJsonPath('data.2.name', 'Weekly report')
        ->assertJsonPath('data.2.is_recommended', false);
    $this->getJson("{$this->api}/templates?search=analytics")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("{$this->api}/templates?search=%25")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->api}/templates?per_page=2")->assertOk()->assertJsonCount(2, 'data');
});

it('makes nothing from a collection that would go past the plan\'s caps', function (): void {
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['workflows' => 2]]);
    $flow = $this->postJson("{$this->api}/workflows/{$this->workflow->id}/template")->json('data.template.id');
    $second = Template::query()->create(['workspace_id' => $this->workspace->id, 'type' => 'workflow', 'name' => 'Second', 'slug' => 'second', 'content' => ['graph' => ['nodes' => [], 'edges' => []]]]);
    $collection = $this->postJson("{$this->api}/template-collections", ['name' => 'Two flows'])->json('data.collection.id');
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $flow])->assertCreated();
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $second->id])->assertCreated();

    $this->postJson("{$this->api}/template-collections/{$collection}/use")->assertStatus(402);

    expect(Workflow::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1);
});

it('still makes a collection after one of its templates is deleted, and drops the deleted item', function (): void {
    $flow = $this->postJson("{$this->api}/workflows/{$this->workflow->id}/template")->json('data.template.id');
    $page = Page::query()->findOrFail($this->postJson("{$this->api}/pages", ['workflow_id' => $this->workflow->id])->json('data.page.id'));
    $form = $this->postJson("{$this->api}/pages/{$page->id}/template")->json('data.template.id');
    $collection = $this->postJson("{$this->api}/template-collections", ['name' => 'Sales starter'])->assertCreated()->json('data.collection.id');
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $form])->assertCreated();
    $this->postJson("{$this->api}/template-collections/{$collection}/items", ['template_id' => $flow])->assertCreated();

    $this->deleteJson("{$this->api}/templates/{$form}")->assertNoContent();

    $result = $this->postJson("{$this->api}/template-collections/{$collection}/use")->assertCreated()->json('data');
    expect(array_column($result['made'], 'type'))->toBe(['workflow'])->and($result['skipped'])->toBe([]);

    TemplateCollectionItem::query()->create(['collection_id' => $collection, 'template_id' => $form, 'position' => 9]);
    $this->getJson("{$this->api}/template-collections/{$collection}")->assertOk()->assertJsonPath('data.collection.items_count', 1)->assertJsonCount(1, 'data.collection.items');
    $orphaned = $this->postJson("{$this->api}/template-collections/{$collection}/use")->assertCreated()->json('data');
    expect($orphaned['skipped'])->toBe([['template_id' => $form, 'reason' => 'This template has been deleted.']]);
});

it('re-describes a collection, keeps its name when a blank one is sent, and takes a template out without deleting it', function (): void {
    $template = Template::query()->create(['workspace_id' => $this->workspace->id, 'type' => 'workflow', 'name' => 'Intake', 'slug' => 'intake', 'content' => []]);
    $collection = TemplateCollection::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sales starter', 'slug' => 'sales-starter', 'created_by' => $this->workspace->owner_id]);
    $item = $collection->items()->create(['template_id' => $template->id, 'position' => 1]);

    $this->patchJson("{$this->api}/template-collections/{$collection->id}", ['name' => '', 'description' => 'For new reps'])
        ->assertOk()
        ->assertJsonPath('data.collection.name', 'Sales starter')
        ->assertJsonPath('data.collection.description', 'For new reps');
    $this->deleteJson("{$this->api}/template-collections/{$collection->id}/items/{$item->id}")->assertNoContent();

    $this->assertModelMissing($item);
    $this->assertModelExists($template);
});

it('gives collections of the same name addresses of their own', function (): void {
    $this->postJson("{$this->api}/template-collections", ['name' => 'Sales starter'])->assertCreated()->assertJsonPath('data.collection.slug', 'sales-starter');
    $this->postJson("{$this->api}/template-collections", ['name' => 'Sales starter'])->assertCreated()->assertJsonPath('data.collection.slug', 'sales-starter-2');
});
