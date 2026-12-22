<?php

declare(strict_types=1);

use App\Data\Ai\SourcePreference;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Ai\PlatformKeyUsage;
use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Ai\AiEndpoint;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Routing\AiRouter;
use App\Services\Ai\Routing\SeatContextRepository;
use App\Services\Ai\Routing\SourceId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Providers\Provider;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $this->model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true, 'member_selectable' => true]);
    $this->model->routes()->create(['execution_provider' => 'openai', 'execution_model_id' => 'gpt-x', 'priority' => 1, 'is_enabled' => true, 'member_selectable' => true, 'member_label' => 'Fast']);
});

/** Give the workspace a working key. */
function workspaceKey(Workspace $workspace, string $provider = 'anthropic'): AiProviderCredential
{
    return AiProviderCredential::query()->create([
        'workspace_id' => $workspace->id,
        'created_by' => $workspace->owner_id,
        'execution_provider' => $provider,
        'data' => ['api_key' => 'sk-workspace-key-1234'],
        'key_hint' => 'sk-w…1234',
        'validation_status' => AiProviderCredentialStatus::Valid,
    ]);
}

/** Route a call to the test model. */
function routeClaude(Workspace $workspace, ?SourcePreference $preference = null): array
{
    return resolve(AiRouter::class)->forCatalog('claude', $workspace->id, $workspace->owner_id, preference: $preference);
}

it('tries the workspace key before the platform, per provider, as its own provider', function (): void {
    WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'platform_usage' => PlatformKeyUsage::Fallback]);
    $key = workspaceKey($this->workspace);

    expect(routeClaude($this->workspace))->toBe(["byok-{$key->id}" => 'claude-x', 'anthropic' => 'claude-x', 'openai' => 'gpt-x'])
        ->and(config('ai.providers.anthropic.key'))->toBe('platform-anthropic')
        ->and($key->fresh()->last_used_at)->not->toBeNull();
});

it('keeps calls on the workspace keys as its key policy says', function (): void {
    $policy = WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'platform_usage' => PlatformKeyUsage::Never]);

    expect(fn (): array => routeClaude($this->workspace))->toThrow(ModelUnavailable::class, 'only runs AI on its own provider keys');

    $key = workspaceKey($this->workspace);
    expect(routeClaude($this->workspace))->toBe(["byok-{$key->id}" => 'claude-x']);

    $policy->update(['platform_usage' => PlatformKeyUsage::WhenNoKey]);
    expect(routeClaude($this->workspace))->toBe(["byok-{$key->id}" => 'claude-x']);

    $key->delete();
    expect(routeClaude($this->workspace))->toBe(['anthropic' => 'claude-x', 'openai' => 'gpt-x']);
});

it('moves a preferred source to the front, and tries only it when strict', function (): void {
    $openai = $this->model->routes()->where('execution_provider', 'openai')->sole();

    expect(routeClaude($this->workspace, SourcePreference::platform($openai->id)))->toBe(['openai' => 'gpt-x', 'anthropic' => 'claude-x'])
        ->and(routeClaude($this->workspace, SourcePreference::platform($openai->id, strict: true)))->toBe(['openai' => 'gpt-x'])
        ->and(fn (): array => routeClaude($this->workspace, SourcePreference::ownKey('anthropic', strict: true)))->toThrow(ModelUnavailable::class, 'Your Anthropic key');
});

it('skips paused providers and endpoints at their limit, and says why when none is left', function (): void {
    AiProviderPause::query()->create(['provider' => 'openai', 'reason' => 'Outage', 'paused_at' => now()]);
    expect(routeClaude($this->workspace))->toBe(['anthropic' => 'claude-x']);

    AiProviderPause::query()->create(['provider' => 'anthropic', 'reason' => 'Outage', 'paused_at' => now()]);
    expect(fn (): array => routeClaude($this->workspace))->toThrow(ModelUnavailable::class, 'temporarily unavailable');

    AiEndpoint::query()->create(['slug' => 'local-llm', 'name' => 'Local', 'base_url' => 'http://llm.test/v1', 'total_requests_per_minute' => 1]);
    $router = resolve(AiRouter::class);

    expect($router->route(['local-llm' => 'llama'], $this->workspace->id, null))->toBe(['local-llm' => 'llama'])
        ->and(config('ai.providers.local-llm.url'))->toBe('http://llm.test/v1');

    try {
        $router->route(['local-llm' => 'llama'], $this->workspace->id, null);
        $this->fail('The second call should have been refused.');
    } catch (ModelUnavailable $busy) {
        expect($busy->status())->toBe(429)->and($busy->errors()['code'])->toBe('model_busy')->and($busy->headers())->toHaveKey('Retry-After');
    }
});

it('refuses a model above the workspace plan', function (): void {
    $pro = Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'tier' => 3, 'credits_monthly' => 5000]);
    $this->model->update(['min_plan_id' => $pro->id]);

    try {
        routeClaude($this->workspace);
        $this->fail('The call should have been refused.');
    } catch (ModelUnavailable $refused) {
        expect($refused->status())->toBe(402)->and($refused->errors())->toBe(['code' => 'model_not_on_plan', 'required_plan' => 'pro']);
    }
});

it('saves the models a workspace offers and the source it picks, and shows them in its catalogue', function (): void {
    Passport::actingAs($this->workspace->owner);
    $base = "/api/v1/workspaces/{$this->workspace->id}";
    $openai = $this->model->routes()->where('execution_provider', 'openai')->sole();

    $other = ModelCatalog::query()->create(['slug' => 'gpt', 'display_name' => 'GPT', 'brand' => 'openai', 'is_active' => true]);
    $this->putJson("{$base}/model-settings", ['default_model_catalog_id' => $this->model->id, 'allowed_model_catalog_ids' => [$other->id]])
        ->assertJsonValidationErrors('default_model_catalog_id');

    $this->putJson("{$base}/model-settings", ['default_model_catalog_id' => $this->model->id, 'allowed_model_catalog_ids' => [$this->model->id]])
        ->assertOk()
        ->assertJsonPath('data.settings.default_model_catalog_id', $this->model->id)
        ->assertJsonPath('data.settings.can_manage', true);

    $this->putJson("{$base}/model-preferences/{$this->model->id}", ['source' => SourceId::forOwnKey('anthropic')])->assertJsonValidationErrors('source');
    $this->putJson("{$base}/model-preferences/{$this->model->id}", ['source' => SourceId::forRoute($openai->id), 'strict' => true])
        ->assertOk()
        ->assertJsonPath('data.preference.selected_source', SourceId::forRoute($openai->id));

    expect(routeClaude($this->workspace))->toBe(['openai' => 'gpt-x']);

    workspaceKey($this->workspace);

    $this->getJson("/api/v1/model-catalog?workspace_id={$this->workspace->id}")
        ->assertOk()
        ->assertJsonPath('data.model_catalog.0.is_default', true)
        ->assertJsonPath('data.model_catalog.0.selected_source', SourceId::forRoute($openai->id))
        ->assertJsonPath('data.model_catalog.0.strict', true)
        ->assertJsonPath('data.model_catalog.0.own_key.provider', 'anthropic')
        ->assertJsonPath('data.model_catalog.0.can_choose_source', true);

    $this->deleteJson("{$base}/model-preferences/{$this->model->id}")->assertOk()->assertJsonPath('data.preference.selected_source', 'auto');
    expect(array_key_first(routeClaude($this->workspace)))->toStartWith('byok-');
});

it('charges a backup endpoint only when a failed call moves on to it', function (): void {
    AiEndpoint::query()->create(['slug' => 'primary-llm', 'name' => 'Primary', 'base_url' => 'http://primary.test/v1']);
    AiEndpoint::query()->create(['slug' => 'backup-llm', 'name' => 'Backup', 'base_url' => 'http://backup.test/v1', 'total_requests_per_minute' => 1]);
    $router = resolve(AiRouter::class);
    $chain = ['primary-llm' => 'a', 'backup-llm' => 'b'];

    expect($router->route($chain, $this->workspace->id, null))->toBe($chain)
        ->and($router->route($chain, $this->workspace->id, null))->toBe($chain);

    event(new AgentFailedOver('invocation-1', Mockery::mock(Agent::class), Mockery::mock(Provider::class, fn ($provider) => $provider->shouldReceive('name')->andReturn('primary-llm')), 'a', ProviderOverloadedException::forProvider('primary-llm')));

    expect($router->route($chain, $this->workspace->id, null))->toBe(['primary-llm' => 'a']);
});

it('applies a key policy change at once on the database cache store', function (): void {
    config()->set('cache.default', 'database');
    $seats = resolve(SeatContextRepository::class);
    expect($seats->for($this->workspace->id, null)->platformUsage)->not->toBe(PlatformKeyUsage::Never);

    WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'platform_usage' => PlatformKeyUsage::Never]);

    expect($seats->for($this->workspace->id, null)->platformUsage)->toBe(PlatformKeyUsage::Never);
});
