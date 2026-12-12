<?php

declare(strict_types=1);

use App\Enums\Ai\AiProviderCredentialStatus;
use App\Jobs\Ai\CheckAiProviderKeyJob;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $this->model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->try = "/api/v1/workspaces/{$this->workspace->id}/model-catalog/claude/try";
    Passport::actingAs($this->workspace->owner);
});

/** Log a call directly. */
function loggedCall(Workspace $workspace, DateTimeInterface $when, array $attributes = []): AiCallEvent
{
    return AiCallEvent::query()->create([
        'occurred_at' => $when, 'workspace_id' => $workspace->id, 'feature' => 'drafting', 'kind' => 'text', 'provider' => 'anthropic',
        'model' => 'claude-x', 'status' => 'ok', 'input_tokens' => 100, 'output_tokens' => 40, 'provider_cost_usd' => 0.25, 'price_status' => 'verified',
        ...$attributes,
    ]);
}

it('answers a model trial and charges it as one', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x', 'content' => [['type' => 'text', 'text' => 'Hi!']],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 300, 'output_tokens' => 80],
    ])]);

    $response = $this->postJson($this->try, ['prompt' => 'Say hi'])
        ->assertOk()
        ->assertJsonPath('data.trial.text', 'Hi!')
        ->assertJsonPath('data.trial.input_tokens', 300)
        ->assertJsonPath('data.trial.completion_tokens', 80)
        ->assertJsonPath('data.trial.served_by_own_key', false);

    expect(CreditTransaction::query()->sole()->only(['credits', 'reason']))->toBe(['credits' => $response->json('data.trial.credits'), 'reason' => 'Model trial (Claude)']);
});

it('says which key was rejected and rechecks it, and refuses a model the workspace does not offer', function (): void {
    Queue::fake();
    $key = AiProviderCredential::query()->create([
        'workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'execution_provider' => 'anthropic',
        'data' => ['api_key' => 'sk-workspace-key-1234'], 'key_hint' => 'sk-w…1234', 'validation_status' => AiProviderCredentialStatus::Valid,
    ]);
    Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);

    $this->postJson($this->try, ['prompt' => 'Say hi'])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, 'Anthropic rejected your key'));
    Queue::assertPushed(CheckAiProviderKeyJob::class, fn (CheckAiProviderKeyJob $job): bool => $job->credentialId === $key->id);
    expect(CreditTransaction::query()->count())->toBe(0);

    $other = ModelCatalog::query()->create(['slug' => 'other', 'display_name' => 'Other', 'brand' => 'acme', 'is_active' => true]);
    WorkspaceModelSettings::query()->create(['workspace_id' => $this->workspace->id, 'allowed_model_catalog_ids' => [$other->id]]);
    $this->postJson($this->try, ['prompt' => 'Say hi'])->assertUnprocessable()->assertJsonPath('message', "This model isn't allowed in this workspace.");
});

it('sums the call log into daily usage per workspace and model, and rebuilds it the same way', function (): void {
    $this->travelTo(now()->setTime(12, 0));
    $other = Workspace::factory()->create();
    loggedCall($this->workspace, now()->subHour());
    loggedCall($this->workspace, now()->subHours(2));
    loggedCall($this->workspace, now()->subHours(3), ['status' => 'failed', 'input_tokens' => 0, 'output_tokens' => 0, 'provider_cost_usd' => 0]);
    loggedCall($this->workspace, now()->subHour(), ['own_key' => true, 'provider_cost_usd' => 0]);
    loggedCall($other, now()->subDay());

    $this->artisan('ai-usage:rollup')->assertSuccessful();
    $this->artisan('ai-usage:rollup')->assertSuccessful();

    $today = ModelUsageDaily::query()->where('workspace_id', $this->workspace->id)->where('own_key', false)->sole();

    expect(ModelUsageDaily::query()->count())->toBe(3)
        ->and($today->only(['calls', 'failed_calls', 'input_tokens', 'output_tokens', 'provider_cost_usd']))->toBe(['calls' => 2, 'failed_calls' => 1, 'input_tokens' => 200, 'output_tokens' => 80, 'provider_cost_usd' => 0.5])
        ->and(ModelUsageDaily::query()->where('workspace_id', $other->id)->sole()->date->toDateString())->toBe(today()->subDay()->toDateString());
});
