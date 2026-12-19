<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Runs\RunStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

/** Make a workflow run started by the workspace's owner. */
function ownersRun(Workspace $workspace): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Invoices', 'slug' => 'invoices', 'created_by' => $workspace->owner_id]);

    return Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $workflow->id, 'workflow_id' => $workflow->id, 'status' => RunStatus::Running, 'triggered_by' => $workspace->owner_id, 'started_at' => now()]);
}

it('lists public run links without showing them, and takes one down', function (): void {
    $headers = superAdminHeaders(superAdmin(SuperAdminRole::Owner));
    $workspace = Workspace::factory()->create();
    $run = ownersRun($workspace);
    $share = new RunShare(['workspace_id' => $workspace->id, 'run_id' => $run->id]);
    $share->forceFill(['token' => str_repeat('a', 40), 'created_by' => $workspace->owner_id])->save();

    $response = $this->getJson('/api/super-admin/v1/run-shares?status=active&sort=views', $headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.workflow', 'Invoices');
    expect($response->getContent())->not->toContain(str_repeat('a', 40));

    $this->deleteJson("/api/super-admin/v1/run-shares/{$share->id}", ['reason' => 'Shows customer data'], $headers)->assertNoContent();
    $this->getJson('/api/super-admin/v1/run-shares?status=active', $headers)->assertJsonPath('data.total', 0);
    $this->getJson('/api/super-admin/v1/run-shares?status=revoked', $headers)->assertJsonPath('data.total', 1);
});

it('fills missing model prices from the public list, and fails cleanly when it can\'t be read', function (): void {
    $model = ModelCatalog::query()->create(['slug' => 'm', 'display_name' => 'M', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'openrouter', 'execution_model_id' => 'anthropic/m', 'priority' => 0, 'is_enabled' => true]);
    Http::fakeSequence('openrouter.ai/*')->push(['data' => [['id' => 'anthropic/m', 'pricing' => ['prompt' => '0.000003', 'completion' => '0.000015']]]])->whenEmpty(Http::response('down', 500));

    $this->artisan('models:sync-prices')->assertSuccessful();
    expect(ModelPrice::query()->where('provider', 'openrouter')->where('model_id', 'anthropic/m')->exists())->toBeTrue();
    $this->artisan('models:sync-prices')->assertFailed();
});

it('tells PostHog what people do by id only, and nothing at all without a token', function (): void {
    Http::fake(['us.i.posthog.com/*' => Http::response(['status' => 1])]);
    Workspace::factory()->create();
    Http::assertNothingSent();

    config()->set('services.posthog.token', 'phc_test');
    $workspace = Workspace::factory()->create();
    ownersRun($workspace)->markCompleted();
    Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => 'workflow', 'runnable_id' => $workspace->id, 'status' => RunStatus::Running, 'triggered_by' => $workspace->owner_id])->markFailed('x');
    $subscription = Subscription::factory()->for($workspace)->create();
    $subscription->touch();

    $sent = Http::recorded()->map(fn (array $pair): array => $pair[0]->data());
    expect($sent->pluck('event')->all())->toBe(['user_signed_up', 'workflow_created', 'run_completed', 'first_run_succeeded', 'run_failed', 'subscription_started'])
        ->and($sent->pluck('distinct_id')->unique()->all())->toBe([$workspace->owner_id])
        ->and($sent[1]['properties']['$groups'])->toBe(['workspace' => $workspace->id])
        ->and($sent->toJson())->not->toContain(User::query()->findOrFail($workspace->owner_id)->email);
    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://us.i.posthog.com/i/v0/e/' && $request['api_key'] === 'phc_test');
});
