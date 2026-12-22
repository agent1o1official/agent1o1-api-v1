<?php

declare(strict_types=1);

use App\Actions\Pages\CreatePage;
use App\Actions\Pages\PublishPage;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\ReferralProgram;
use App\Models\Pages\PageSubmission;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.pricing.price_enforcement', 'off');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['public_pages' => true]]);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Greeter', 'slug' => 'greeter-'.Str::random(4)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [
        ['key' => 'in', 'type' => 'workflow_input', 'config' => ['name' => 'name', 'label' => 'Your name', 'required' => true]],
        ['key' => 'secret', 'type' => 'workflow_output', 'config' => ['name' => 'internal', 'value' => 'hidden']],
        ['key' => 'out', 'type' => 'workflow_output', 'config' => ['name' => 'greeting', 'value' => 'Hello {{ input.name }}']],
    ], 'edges' => [['from' => 'in', 'to' => 'secret'], ['from' => 'secret', 'to' => 'out']]]);
    resolve(PublishWorkflow::class)->handle($workflow);

    $owner = $this->workspace->owner;
    $this->page = resolve(CreatePage::class)->handle($workflow, $owner);
    $content = $this->page->content;
    $content['blocks'] = array_values(array_filter($content['blocks'], fn (array $block): bool => $block['type'] !== 'output' || $block['props']['output_name'] !== 'internal'));
    $this->page->update(['content' => $content]);
    resolve(PublishPage::class)->handle($this->page->refresh(), $owner);
    $this->page->forceFill(['access' => 'link'])->save();
    $this->public = "/api/v1/p/{$this->page->public_token}";
});

it('serves a live public page to strangers, runs the Playbook on submit, and shows only the outputs the page shows', function (): void {
    $this->getJson($this->public)->assertOk()
        ->assertJsonPath('data.page.name', 'Greeter')
        ->assertJsonPath('data.page.branding.show', true)
        ->assertJsonPath('data.page.locked', false);
    expect(collect($this->getJson($this->public)->json('data.page.blocks'))->firstWhere('type', 'field')['field']['label'] ?? null)->toBe('Your name');

    $this->postJson("{$this->public}/submissions", ['input' => []])->assertUnprocessable()->assertJsonValidationErrors('input.name');
    $response = $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(202)->assertJsonPath('data.submission.state', 'completed');
    expect($response->json('data.submission.outputs'))->toBe(['greeting' => 'Hello Ana'])->and($response->json('data.submission'))->not->toHaveKey('run_id');

    $submission = $response->json('data.submission.id');
    $this->getJson("{$this->public}/submissions/{$submission}")->assertNotFound();
    $this->getJson("{$this->public}/submissions/{$submission}", ['X-Submission-Secret' => 'wrong'])->assertNotFound();
    $this->getJson("{$this->public}/submissions/{$submission}", ['X-Submission-Secret' => $response->json('data.secret')])->assertOk()->assertJsonPath('data.submission.outputs.greeting', 'Hello Ana');

    $this->postJson("{$this->public}/events", ['type' => 'start'])->assertNoContent();
    $this->getJson("{$this->public}/meta")->assertOk()->assertJsonPath('data.meta.title', 'Greeter');

    $this->page->update(['max_runs_per_day' => 1]);
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Bo']])->assertStatus(429);

    $this->page->forceFill(['access' => 'workspace'])->save();
    $this->getJson($this->public)->assertNotFound();
});

it('keeps a password page locked until the password is given, and the token stops working when the password changes', function (): void {
    $this->page->forceFill(['access' => 'password', 'password' => 'open-sesame'])->save();

    $this->getJson($this->public)->assertOk()->assertJsonPath('data.page.locked', true)->assertJsonPath('data.page.blocks', []);
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertForbidden();
    $this->postJson("{$this->public}/unlock", ['password' => 'nope'])->assertUnprocessable();

    $token = $this->postJson("{$this->public}/unlock", ['password' => 'open-sesame'])->assertOk()->json('data.access_token');
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']], ['X-Page-Access' => $token])->assertStatus(202);

    $this->page->forceFill(['password' => 'new-password'])->save();
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']], ['X-Page-Access' => $token])->assertForbidden();
});

it('lets members use and test pages, see each submission, export them, and read the stats per version', function (): void {
    Passport::actingAs($this->workspace->owner);
    $this->page->forceFill(['published_variant_content' => $this->page->published_content, 'variant_content' => $this->page->content, 'variant_split' => 99])->save();

    $this->getJson($this->public, ['X-Page-Visitor' => 'visitor-0001'])->assertOk();
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']], ['X-Page-Visitor' => 'visitor-0001'])->assertStatus(202);
    $this->postJson("{$this->api}/pages/{$this->page->id}/submissions", ['input' => ['name' => 'Tess'], 'test' => true])->assertStatus(202)->assertJsonPath('data.submission.is_test', true);

    $this->getJson("{$this->api}/pages/{$this->page->id}/submissions?include_tests=0")->assertOk()->assertJsonCount(1, 'data.submissions')->assertJsonPath('data.submissions.0.status', 'completed');
    $id = PageSubmission::query()->where('is_test', true)->value('id');
    $this->getJson("{$this->api}/pages/{$this->page->id}/submissions/{$id}")->assertOk()->assertJsonPath('data.submission.outputs.greeting', 'Hello Tess')->assertJsonPath('data.submission.run_id', PageSubmission::query()->find($id)?->run_id);

    $csv = $this->get("{$this->api}/pages/{$this->page->id}/submissions/export")->assertOk()->streamedContent();
    expect($csv)->toContain('Your name')->toContain('Hello Ana')->toContain('Hello Tess')->not->toContain('hidden');

    $insights = $this->getJson("{$this->api}/pages/{$this->page->id}/insights?days=7")->assertOk()->json('data.insights');
    expect($insights['totals']['views'])->toBe(1)->and($insights['totals']['submissions'])->toBe(1)->and($insights['variants'])->toHaveCount(2);

    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => 'viewer', 'joined_at' => now()]);
    Passport::actingAs($viewer);
    $this->get("{$this->api}/pages/{$this->page->id}/submissions/export")->assertForbidden();
});

it('lists and exports only the submissions matching the filters, each with what the page showed and how long it took', function (): void {
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(202);
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Bo']])->assertStatus(202);
    $bo = PageSubmission::query()->latest('id')->firstOrFail();
    $bo->forceFill(['variant' => 'b', 'created_at' => now()->subDays(10)])->save();
    $bo->run->forceFill(['started_at' => now()->subSeconds(12), 'finished_at' => now()])->save();
    Passport::actingAs($this->workspace->owner);

    $this->getJson("{$this->api}/pages/{$this->page->id}/submissions?variant=b&status=completed")->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.submissions.0.outputs', ['greeting' => 'Hello Bo'])
        ->assertJsonPath('data.submissions.0.duration_seconds', 12);
    $this->getJson("{$this->api}/pages/{$this->page->id}/submissions")->assertOk()->assertJsonPath('data.total', 2);

    $export = fn (string $filters): string => $this->get("{$this->api}/pages/{$this->page->id}/submissions/export?{$filters}")->assertOk()->streamedContent();
    expect($export('variant=b'))->toContain('Hello Bo')->not->toContain('Hello Ana')
        ->and($export('from='.now()->subDay()->toDateString()))->toContain('Hello Ana')->not->toContain('Hello Bo')
        ->and($export('status=failed'))->not->toContain('Hello');
    $this->getJson("{$this->api}/pages/{$this->page->id}/submissions/export?status=nope")->assertJsonValidationErrors('status');
});

it('puts the maker\'s referral code in the badge\'s link only while a referral programme runs and the code works', function (): void {
    $link = fn (): string => $this->getJson($this->public)->assertOk()->json('data.page.branding.url');
    expect($link())->toContain('utm_content='.$this->page->id)->not->toContain('ref=');

    ReferralProgram::query()->create(['name' => 'Give and get', 'is_active' => true, 'hold_days' => 14]);
    $code = resolve(ReferralCodes::class)->for($this->workspace->owner);
    expect($link())->toContain("ref={$code->code}");

    $code->update(['is_active' => false]);
    expect($link())->not->toContain('ref=');
});

it('keeps a password page\'s text and images out of its link card', function (): void {
    $content = $this->page->published_content;
    $content['blocks'] = [
        ['id' => 'note', 'type' => 'text', 'width' => 'full', 'props' => ['markdown' => 'Members only discount code']],
        ['id' => 'photo', 'type' => 'image', 'width' => 'full', 'props' => ['url' => 'https://example.com/private.png']],
        ...$content['blocks'],
    ];
    $this->page->forceFill(['published_content' => $content, 'access' => 'password', 'password' => 'open-sesame'])->save();

    $meta = $this->getJson("{$this->public}/meta")->assertOk()->json('data.meta');

    expect($meta['description'])->not->toContain('discount')->and($meta['image_url'])->toBeNull();
});

it('says a page of a deleted workspace is not there', function (): void {
    $this->workspace->delete();

    $this->getJson($this->public)->assertNotFound();
});

it('exports a visitor\'s quotes and backslashes without letting them start a new cell', function (): void {
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'a\\",=1+1']])->assertStatus(202);
    Passport::actingAs($this->workspace->owner);

    $csv = $this->get("{$this->api}/pages/{$this->page->id}/submissions/export")->assertOk()->streamedContent();
    $cells = array_merge(...array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($csv))));

    expect($cells)->toContain('a\\",=1+1')->not->toContain('=1+1');
});

it('closes the public link while the plan no longer shares pages, and opens it again after an upgrade', function (): void {
    Plan::query()->where('slug', 'free')->update(['features' => []]);
    $this->getJson($this->public)->assertNotFound();
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertNotFound();

    Plan::query()->where('slug', 'free')->update(['features' => ['public_pages' => true]]);
    $this->getJson($this->public)->assertOk();
});

it('runs a visitor\'s submission as the owner once the member who published the page has left', function (): void {
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Admin, 'joined_at' => now()]);
    $this->page->forceFill(['published_by' => $member->id])->save();
    $first = $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(202)->json('data.submission.id');

    $this->workspace->members()->where('user_id', $member->id)->firstOrFail()->delete();
    $second = $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Bo']])->assertStatus(202)->json('data.submission.id');

    expect(PageSubmission::query()->findOrFail($first)->run?->triggered_by)->toBe($member->id)
        ->and(PageSubmission::query()->findOrFail($second)->run?->triggered_by)->toBe($this->workspace->owner_id);
});

it('keeps the day\'s allowance for runs that never started', function (): void {
    $this->page->update(['max_runs_per_day' => 1]);
    $workflow = $this->page->workflow;
    $version = $workflow->current_version_id;
    $workflow->forceFill(['current_version_id' => null])->save();

    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(503);
    expect(PageSubmission::query()->count())->toBe(0);

    $workflow->forceFill(['current_version_id' => $version])->save();
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(202);
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Bo']])->assertStatus(429);
});

it('keeps the workspace\'s plan to itself when its Playbooks are all busy', function (): void {
    config()->set('billing.default_plan', 'free');
    Plan::query()->where('slug', 'free')->update(['limits' => ['max_concurrent_runs' => 1]]);
    Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Running, 'started_at' => now()]);

    $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']])->assertStatus(503)->assertJsonPath('message', 'This page can\'t run right now. Please try again later.');
});

it('keeps an old result to the outputs that were published when it was made, after a variant is removed and the draft edited', function (): void {
    $this->page->forceFill(['published_variant_content' => $this->page->published_content, 'variant_content' => $this->page->content, 'variant_split' => 100])->save();
    $response = $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']], ['X-Page-Visitor' => 'visitor-0002'])->assertStatus(202);
    $submission = PageSubmission::query()->findOrFail($response->json('data.submission.id'));
    expect($submission->variant)->toBe('b');

    $draft = $this->page->content;
    $draft['blocks'][] = ['id' => 'extra', 'type' => 'output', 'width' => 'full', 'props' => ['output_name' => 'internal']];
    $this->page->forceFill(['published_variant_content' => null, 'variant_content' => null, 'variant_split' => 0, 'content' => $draft])->save();

    $this->getJson("{$this->public}/submissions/{$submission->id}", ['X-Submission-Secret' => $response->json('data.secret')])
        ->assertOk()->assertJsonPath('data.submission.outputs', ['greeting' => 'Hello Ana']);
});

it('shows a submission as waiting when only blocked branches remain, and as running while another branch still works', function (): void {
    $submit = fn () => $this->postJson("{$this->public}/submissions", ['input' => ['name' => 'Ana']]);
    $secret = $submit()->json('data.secret');
    $submission = PageSubmission::query()->latest('id')->firstOrFail();
    $run = $submission->run;
    $read = fn (): ?string => $this->getJson("{$this->public}/submissions/{$submission->id}", ['X-Submission-Secret' => $secret])->json('data.submission.state');
    $listed = fn (string $status): int => count($this->getJson("{$this->api}/pages/{$this->page->id}/submissions?status={$status}")->assertOk()->json('data.submissions'));
    Passport::actingAs($this->workspace->owner);

    $run->nodeRuns()->delete();
    $run->forceFill(['status' => RunStatus::Running, 'finished_at' => null])->save();
    $run->nodeRuns()->create(['key' => 'ask', 'type' => 'human_approval', 'input' => [], 'status' => NodeRunStatus::AwaitingApproval]);
    $busy = $run->nodeRuns()->create(['key' => 'work', 'type' => 'string', 'input' => [], 'status' => NodeRunStatus::Running]);

    expect($read())->toBe('running')->and($listed('running'))->toBe(1)->and($listed('waiting'))->toBe(0);

    $busy->forceFill(['status' => NodeRunStatus::Completed, 'finished_at' => now()])->save();

    expect($read())->toBe('waiting')->and($listed('waiting'))->toBe(1)->and($listed('running'))->toBe(0);
});

it('refuses more text from a visitor than the workspace should pay for', function (): void {
    $this->postJson("{$this->public}/submissions", ['input' => ['name' => str_repeat('é', 60_000)]])
        ->assertUnprocessable()->assertJsonValidationErrors('input');

    expect(PageSubmission::query()->count())->toBe(0);
});
