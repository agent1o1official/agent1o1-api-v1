<?php

declare(strict_types=1);

use App\Actions\Skills\CreateSkill;
use App\Ai\Tools\Runtime\UseSkillTool;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Runtime\Session;
use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/skills";
    Passport::actingAs($this->workspace->owner);
});

it('creates a skill with its references and scripts, and refuses a name already taken in any case', function (): void {
    $id = $this->postJson($this->base, [
        'name' => 'Weekly report',
        'instructions' => 'Summarise the week.',
        'references' => [['title' => 'Template', 'content' => '## Wins'], ['title' => 'Tone', 'content' => 'Plain.']],
        'scripts' => [['name' => 'totals', 'language' => 'python', 'code' => 'print(1)']],
    ])->assertCreated()->assertJsonPath('data.skill.version', 1)->json('data.skill.id');

    $skill = Skill::query()->findOrFail($id);

    expect($skill->slug)->toStartWith('weekly-report-')
        ->and($skill->references->pluck('title')->all())->toBe(['Template', 'Tone'])
        ->and($skill->scripts()->sole()->language)->toBe('python')
        ->and($skill->toPrompt())->toBe("# Skill: Weekly report\nSummarise the week.\n\n## Reference: Template\n## Wins\n\n## Reference: Tone\nPlain.");

    $this->postJson($this->base, ['name' => 'WEEKLY REPORT', 'instructions' => 'x'])->assertJsonValidationErrors('name');
    $this->getJson($this->base)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("{$this->base}/{$id}")->assertOk()->assertJsonPath('data.skill.name', 'Weekly report');
});

it('bumps the version when what an agent reads changes', function (): void {
    $id = $this->postJson($this->base, ['name' => 'Triage', 'instructions' => 'Sort tickets.'])->json('data.skill.id');

    $this->patchJson("{$this->base}/{$id}", ['color' => '#6366F1'])->assertOk()->assertJsonPath('data.skill.version', 1);
    $this->patchJson("{$this->base}/{$id}", ['instructions' => 'Sort tickets by urgency.'])->assertOk()->assertJsonPath('data.skill.version', 2);
    $reference = $this->postJson("{$this->base}/{$id}/references", ['title' => 'Levels', 'content' => 'P1, P2'])->assertCreated()->json('data.reference.id');
    $this->patchJson("{$this->base}/{$id}/references/{$reference}", ['content' => 'P1, P2, P3'])->assertOk();

    expect(Skill::query()->findOrFail($id)->version)->toBe(4);
});

it('keeps a synced skill to its repository, apart from how it is shown and shared', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'skill_source_id' => (string) Str::uuid(), 'created_by' => $this->workspace->owner_id, 'name' => 'Synced', 'slug' => 'synced', 'instructions' => 'From GitHub.']);

    $this->patchJson("{$this->base}/{$skill->id}", ['color' => '#EF4444', 'is_shared' => true])->assertOk();
    $this->patchJson("{$this->base}/{$skill->id}", ['instructions' => 'Changed here.'])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'synced from GitHub'));
    $this->postJson("{$this->base}/{$skill->id}/scripts", ['name' => 'x', 'language' => 'bash', 'code' => 'echo'])->assertUnprocessable();
    $this->deleteJson("{$this->base}/{$skill->id}")->assertUnprocessable();

    Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Own', 'slug' => 'own', 'instructions' => 'x', 'is_shared' => true]);
    $this->getJson($this->base)->assertOk()->assertJsonCount(2, 'data');
});

it('changes and removes a script', function (): void {
    $id = $this->postJson($this->base, ['name' => 'Totals', 'instructions' => 'x'])->json('data.skill.id');
    $script = $this->postJson("{$this->base}/{$id}/scripts", ['name' => 'sum', 'language' => 'python', 'code' => 'print(1)'])->assertCreated()->json('data.script.id');

    $this->patchJson("{$this->base}/{$id}/scripts/{$script}", ['code' => 'print(2)'])->assertOk()->assertJsonPath('data.script.code', 'print(2)');
    $this->deleteJson("{$this->base}/{$id}/scripts/{$script}")->assertNoContent();

    expect(Skill::query()->findOrFail($id)->scripts()->count())->toBe(0);
});

it('gives an agent a skill\'s reference material with its instructions', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Triage', 'slug' => 'triage', 'instructions' => 'Sort tickets.', 'is_shared' => true]);
    $skill->references()->create(['title' => 'Levels', 'content' => 'P1, P2']);
    $session = (new Session)->forceFill(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id]);

    expect(new UseSkillTool($session)->handle(new Request(['slug' => 'triage'])))->toBe("# Skill: Triage\nSort tickets.\n\n## Reference: Levels\nP1, P2");
});

it('lets members read skills but only editors change them', function (): void {
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member']);
    Passport::actingAs($member);

    $this->getJson($this->base)->assertOk();
    $this->postJson($this->base, ['name' => 'Mine', 'instructions' => 'x'])->assertForbidden();
});

it('keeps a skill\'s script source to those who manage skills', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Report', 'slug' => 'report', 'instructions' => 'x', 'is_shared' => true]);
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member']);

    $this->getJson("{$this->base}/{$skill->id}/scripts")->assertOk();

    Passport::actingAs($member);

    $this->getJson("{$this->base}/{$skill->id}/scripts")->assertForbidden();
});

it('hides a private skill from everyone but its creator', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Mine', 'slug' => 'mine', 'instructions' => 'x']);
    $editor = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $editor->id, 'role' => 'editor']);

    $this->getJson($this->base)->assertJsonCount(1, 'data');

    Passport::actingAs($editor);

    $this->getJson($this->base)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}/{$skill->id}")->assertNotFound();
    $this->getJson("{$this->base}/{$skill->id}/references")->assertNotFound();
    $this->getJson("{$this->base}/{$skill->id}/scripts")->assertNotFound();
    $this->patchJson("{$this->base}/{$skill->id}", ['is_shared' => true])->assertNotFound();
    $this->postJson("{$this->base}/{$skill->id}/copy")->assertNotFound();
});

it('passes a private skill whose creator is gone to those who manage skills', function (): void {
    $creator = User::factory()->create();
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $creator->id, 'name' => 'Left', 'slug' => 'left', 'instructions' => 'x']);
    $creator->delete();
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member']);

    $this->getJson($this->base)->assertJsonCount(1, 'data');
    $this->patchJson("{$this->base}/{$skill->id}", ['color' => '#EF4444'])->assertOk();

    Passport::actingAs($member);

    $this->getJson($this->base)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}/{$skill->id}")->assertNotFound();
    $session = (new Session)->forceFill(['workspace_id' => $this->workspace->id, 'user_id' => $member->id]);
    expect(new UseSkillTool($session)->handle(new Request(['slug' => 'left'])))->toBe('No such skill.');
});

it('numbers the names of copies and of skills made without validation', function (): void {
    $skill = resolve(CreateSkill::class)->handle($this->workspace, $this->workspace->owner, ['name' => 'Triage', 'instructions' => 'x']);

    expect(resolve(CreateSkill::class)->handle($this->workspace, $this->workspace->owner, ['name' => 'triage', 'instructions' => 'x'])->name)->toBe('triage (2)');

    $this->postJson("{$this->base}/{$skill->id}/copy")->assertJsonPath('data.skill.name', 'Triage (copy)');
    $this->postJson("{$this->base}/{$skill->id}/copy")->assertJsonPath('data.skill.name', 'Triage (copy) (2)');
});

it('limits script code and keeps added references in order', function (): void {
    $id = $this->postJson($this->base, ['name' => 'Totals', 'instructions' => 'x'])->json('data.skill.id');

    $this->postJson("{$this->base}/{$id}/scripts", ['name' => 'big', 'language' => 'bash', 'code' => str_repeat('a', 262145)])->assertJsonValidationErrors('code');
    $this->postJson("{$this->base}/{$id}/references", ['title' => 'First', 'content' => '1'])->assertJsonPath('data.reference.sort_order', 0);
    $this->postJson("{$this->base}/{$id}/references", ['title' => 'Second', 'content' => '2'])->assertJsonPath('data.reference.sort_order', 1);

    expect(Skill::query()->findOrFail($id)->references->pluck('title')->all())->toBe(['First', 'Second']);
});

it('drafts a skill on the chosen model, keeping only allowed values, and charges it', function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x',
        'content' => [['type' => 'text', 'text' => json_encode([
            'name' => 'Refund replies', 'description' => 'Answers refund requests.', 'category' => 'Support', 'icon' => 'Zap', 'color' => '#10A37F',
            'tags' => ['refunds', 'refunds', 'support'], 'instructions' => 'Check the order, then reply.',
            'references' => [['title' => 'Policy', 'content' => '14 days.'], ['title' => '', 'content' => 'dropped']],
            'scripts' => [['name' => 'days', 'description' => 'Days since order.', 'language' => 'cobol', 'code' => 'x']],
        ])]],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 400, 'output_tokens' => 300],
    ])]);

    $this->postJson("{$this->base}/draft", ['prompt' => 'Help me answer refund emails', 'model_catalog_id' => $model->id])
        ->assertOk()
        ->assertJsonPath('data.draft.name', 'Refund replies')
        ->assertJsonPath('data.draft.category', 'General')
        ->assertJsonPath('data.draft.icon', 'Zap')
        ->assertJsonPath('data.draft.tags', ['refunds', 'support'])
        ->assertJsonCount(1, 'data.draft.references')
        ->assertJsonCount(0, 'data.draft.scripts');

    expect(CreditTransaction::query()->sole()->reason)->toBe('Skill draft');
});

it('removes a reference as a new version of the skill, and answers 404 for another skill\'s', function (): void {
    $skill = Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Triage', 'slug' => 'triage', 'instructions' => 'Sort.', 'version' => 1]);
    $other = Skill::query()->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Report', 'slug' => 'report', 'instructions' => 'Write.', 'version' => 1]);
    $reference = $skill->references()->create(['title' => 'Levels', 'content' => 'P1, P2']);

    $this->deleteJson("{$this->base}/{$other->id}/references/{$reference->id}")->assertNotFound();
    $this->assertModelExists($reference);
    $this->deleteJson("{$this->base}/{$skill->id}/references/{$reference->id}")->assertNoContent();

    $this->assertModelMissing($reference);
    expect($skill->refresh()->version)->toBe(2)
        ->and($other->refresh()->version)->toBe(1);
});
