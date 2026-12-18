<?php

declare(strict_types=1);

use App\Enums\Ai\ModelPriceStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Auth\User;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Catalog\PriceGate;
use App\Services\Ai\Usage\CreditMeter;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('billing.credit_value_usd', 0.005);
    config()->set('ai.pricing.orchestration_fee_rate', 0.0);
    config()->set('ai.pricing.compute_credits_per_minute', 5);
});

/** Add a catalogue model with routes. */
function catalogModel(string $slug, array $routes, array $attributes = []): ModelCatalog
{
    $model = ModelCatalog::query()->create(['slug' => $slug, 'display_name' => $slug, 'brand' => 'acme', ...$attributes]);

    foreach ($routes as $priority => [$provider, $id, $enabled]) {
        $model->routes()->create(['execution_provider' => $provider, 'execution_model_id' => $id, 'priority' => $priority, 'is_enabled' => $enabled]);
    }

    return $model;
}

it('bills a call at its real cost in credits, cached tokens and long context included', function (): void {
    ModelPrice::query()->create(['provider' => 'acme', 'model_id' => 'm1', 'input_per_mtok' => 10.0, 'output_per_mtok' => 20.0, 'cache_read_per_mtok' => 1.0, 'long_context_threshold' => 100_000, 'long_input_per_mtok' => 20.0, 'long_output_per_mtok' => 40.0]);
    $meter = resolve(CreditMeter::class);

    // Over the long-context threshold: 1M input at $20 + 0.5M output at $40 = $40, which is 8,000 credits.
    expect($meter->chatTurn(['provider' => 'acme', 'model' => 'm1', 'input_tokens' => 1_000_000, 'output_tokens' => 500_000])['reasoning'])->toBe(8_000)
        ->and($meter->chatTurn(['provider' => 'acme', 'model' => 'm1', 'input_tokens' => 50_000, 'cache_read_input_tokens' => 50_000, 'output_tokens' => 0])['reasoning'])->toBe(10)
        ->and($meter->chatTurn(['provider' => 'acme', 'model' => 'm1', 'input_tokens' => 50_000, 'output_tokens' => 0])['total'])->toBe(101);
});

it('bills an unpriced model at the dearest price of its tier', function (): void {
    catalogModel('dear', [['acme', 'dear', true]], ['cost_tier' => 3]);
    catalogModel('unknown', [['acme', 'unknown', true]], ['cost_tier' => 3]);
    ModelPrice::query()->create(['provider' => 'acme', 'model_id' => 'dear', 'input_per_mtok' => 30.0, 'output_per_mtok' => 60.0]);

    $usage = ['provider' => 'acme', 'model' => 'unknown', 'input_tokens' => 1_000_000, 'output_tokens' => 0];

    expect(resolve(CreditMeter::class)->chatTurn($usage)['reasoning'])->toBe(6_000)
        ->and(resolve(CreditMeter::class)->providerCost($usage))->toMatchArray(['usd' => 30.0, 'priced' => false, 'status' => 'unpriced']);
});

it('bills every unpriced model at the configured fallback in flat mode', function (): void {
    config()->set('ai.pricing.unpriced_fallback', ['mode' => 'flat', 'input' => 5.0, 'output' => 10.0]);
    catalogModel('dear', [['acme', 'dear', true]], ['cost_tier' => 3]);
    catalogModel('unknown', [['acme', 'unknown', true]], ['cost_tier' => 3]);
    ModelPrice::query()->create(['provider' => 'acme', 'model_id' => 'dear', 'input_per_mtok' => 30.0, 'output_per_mtok' => 60.0]);

    expect(resolve(CreditMeter::class)->providerCost(['provider' => 'acme', 'model' => 'unknown', 'input_tokens' => 1_000_000, 'output_tokens' => 0]))->toMatchArray(['usd' => 5.0, 'priced' => false]);
});

it('charges a call on the workspace key only for compute and its own fee', function (): void {
    config()->set('ai.pricing.own_key_fee_rate', 0.5);
    ModelPrice::query()->create(['provider' => 'acme', 'model_id' => 'm1', 'input_per_mtok' => 10.0, 'output_per_mtok' => 10.0]);

    $turn = resolve(CreditMeter::class)->chatTurn(['provider' => 'acme', 'model' => 'm1', 'input_tokens' => 1_000_000, 'output_tokens' => 0, 'own_key' => true]);

    expect($turn)->toMatchArray(['reasoning' => 0, 'waived_reasoning' => 2_000, 'compute' => 1, 'orchestration' => 1001, 'total' => 1002]);
});

it('runs a model through its enabled routes in order, and a retired model through its replacement', function (): void {
    catalogModel('new', [['anthropic', 'new-1', true]]);
    catalogModel('old', [['openai', 'old-1', true]], ['is_active' => false, 'replacement_slug' => 'new']);
    catalogModel('multi', [['openrouter', 'x/multi', false], ['anthropic', 'multi-1', true], ['bedrock', 'multi-b', true]]);
    $resolver = resolve(ModelCatalogResolver::class);

    expect($resolver->providerChain('multi'))->toBe(['anthropic' => 'multi-1', 'bedrock' => 'multi-b'])
        ->and($resolver->providerChain('old'))->toBe(['anthropic' => 'new-1']);

    ModelCatalog::query()->where('slug', 'multi')->sole()->routes()->update(['is_enabled' => false]);
    ModelCatalogResolver::forgetAll();

    expect(fn () => $resolver->providerChain('multi'))->toThrow(RuntimeException::class);
});

it('refuses platform calls on unverified prices only when enforcing', function (): void {
    ModelPrice::query()->create(['provider' => 'acme', 'model_id' => 'm1', 'input_per_mtok' => 1.0, 'output_per_mtok' => 1.0, 'status' => ModelPriceStatus::Unverified]);
    $gate = resolve(PriceGate::class);

    config()->set('ai.pricing.price_enforcement', 'warn');
    expect($gate->allowsPlatformCall('acme', 'm1'))->toBeTrue();

    config()->set('ai.pricing.price_enforcement', 'enforce');
    expect($gate->allowsPlatformCall('acme', 'm1'))->toBeFalse();

    ModelPrice::query()->where('model_id', 'm1')->update(['status' => ModelPriceStatus::Verified]);
    ModelPrice::query()->first()?->touch();
    expect($gate->allowsPlatformCall('acme', 'm1'))->toBeTrue();
});

it('seeds the catalogue and prices once, and lists only public models', function (): void {
    syncSetup('model-prices');
    syncSetup('model-prices');
    config()->set('ai.providers.anthropic.key', 'sk-test');
    Passport::actingAs(User::factory()->create());

    $public = ModelCatalog::query()->where('is_internal', false)->where('is_active', true)->count();

    expect(ModelPrice::query()->count())->toBe(7)
        ->and(ModelPrice::query()->first()?->versions()->count())->toBe(1);

    $response = $this->getJson('/api/v1/model-catalog')->assertOk()->assertJsonCount($public, 'data.model_catalog');
    $haiku = collect($response->json('data.model_catalog'))->firstWhere('slug', 'claude-haiku-4-5');

    expect($haiku)->toMatchArray(['is_available' => true])
        ->and($haiku['credits_per_message'])->toBeGreaterThan(0);
});

it('seeds no model switched on that has no route to run it, and leaves the switch to the admin afterwards', function (): void {
    syncSetup('model-catalog');

    $dead = ModelCatalog::query()->where('is_active', true)->whereDoesntHave('routes', fn (Builder $query) => $query->where('is_enabled', true))->pluck('slug');
    expect($dead->all())->toBe([])
        ->and(ModelCatalog::query()->where('is_active', false)->count())->toBeGreaterThan(0);

    $off = ModelCatalog::query()->where('is_active', false)->firstOrFail();
    $off->update(['is_active' => true]);
    syncSetup('model-catalog');

    expect($off->refresh()->is_active)->toBeTrue();
});
