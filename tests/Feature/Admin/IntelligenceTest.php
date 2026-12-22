<?php

declare(strict_types=1);

use App\Ai\Agents\Admin\AdminAnalystAgent;
use App\Enums\Admin\ForecastKind;
use App\Enums\Admin\SuperAdminRole;
use App\Enums\Ai\PriceEnforcement;
use App\Exceptions\Billing\CostLimitReached;
use App\Models\Admin\AdminRecommendation;
use App\Models\Admin\Forecast;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Admin\WeeklyBriefingMessage;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Experiments;
use App\Services\Billing\Guardrails\CostGuard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Ai\Tools\Request;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->admin);
    $this->paying = Workspace::factory()->create(['name' => 'Paying Co']);
    $this->free = Workspace::factory()->create(['name' => 'Heavy Free User']);
    Subscription::factory()->create(['workspace_id' => $this->paying->id, 'plan_id' => Plan::factory()->create(['slug' => 'team', 'price_monthly' => 3000])->id, 'created_at' => now()->subMonths(2)]);
    ModelUsageDaily::query()->create(['date' => now()->toDateString(), 'workspace_id' => $this->paying->id, 'provider' => 'anthropic', 'model' => 'claude', 'calls' => 10, 'provider_cost_usd' => 4.5]);
    ModelUsageDaily::query()->create(['date' => now()->toDateString(), 'workspace_id' => $this->free->id, 'provider' => 'anthropic', 'model' => 'claude', 'calls' => 90, 'provider_cost_usd' => 12]);
});

it('weighs each customer revenue against what their AI use cost', function (): void {
    $this->getJson('/api/super-admin/v1/intelligence/economics', $this->headers)->assertOk()
        ->assertJsonPath('data.revenue_cents', 3000)->assertJsonPath('data.payment_fees_cents', 90)->assertJsonPath('data.ai_cost_cents', 1650)->assertJsonPath('data.margin_cents', 1260)->assertJsonPath('data.subsidised_workspaces', 1);

    $this->getJson('/api/super-admin/v1/intelligence/economics/customers', $this->headers)->assertOk()->assertJsonPath('data.0.name', 'Heavy Free User');
    $this->getJson('/api/super-admin/v1/intelligence/risks/margin-at-risk', $this->headers)->assertOk()->assertJsonCount(1, 'data');
});

it('works out recommendations once, and keeps a dismissed one dismissed', function (): void {
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);

    Log::spy();

    $this->postJson('/api/super-admin/v1/intelligence/recommendations/refresh', [], $this->headers)->assertOk()->assertJsonPath('data.open', 3);
    $id = AdminRecommendation::query()->where('kind', 'price')->value('id');
    $this->patchJson("/api/super-admin/v1/intelligence/recommendations/{$id}", ['status' => 'dismissed'], $this->headers)->assertOk();

    $this->artisan('super-admin:recommend')->assertSuccessful();
    expect(AdminRecommendation::query()->where('status', 'open')->count())->toBe(2);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, '3 new recommendations'))->once();
});

it('applies a recommendation in one click and refuses one with nothing to apply', function (): void {
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);
    $owner = superAdmin(SuperAdminRole::Owner);
    $headers = superAdminHeaders($owner);
    $this->artisan('super-admin:recommend')->assertSuccessful();

    $enforce = AdminRecommendation::query()->where('kind', 'price_enforcement')->value('id');
    $this->postJson("/api/super-admin/v1/intelligence/recommendations/{$enforce}/apply", stepUp($owner), $headers)->assertOk()->assertJsonPath('data.status', 'done');
    expect(PriceEnforcement::current())->toBe(PriceEnforcement::Enforce);
    $this->postJson("/api/super-admin/v1/intelligence/recommendations/{$enforce}/apply", stepUp($owner), $headers)->assertStatus(409);

    $price = AdminRecommendation::query()->where('kind', 'price')->value('id');
    $this->postJson("/api/super-admin/v1/intelligence/recommendations/{$price}/apply", stepUp($owner), $headers)->assertStatus(409);
});

it('forecasts revenue and spend ahead', function (): void {
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/revenue?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data.projected');
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/spend?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data.projected');
    $this->getJson('/api/super-admin/v1/intelligence/calls', superAdminHeaders(superAdmin(SuperAdminRole::Support)))->assertOk();
});

it('says when ai spend will reach the platform daily budget', function (): void {
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/spend?days=7', $this->headers)->assertOk()
        ->assertJsonPath('data.daily_budget', null)
        ->assertJsonPath('data.budget_reached_on', null);

    config()->set('billing.guardrails.platform_daily_budget_usd', 1);

    $this->getJson('/api/super-admin/v1/intelligence/forecasts/spend?days=7', $this->headers)->assertOk()
        ->assertJsonPath('data.daily_budget', 100)
        ->assertJsonPath('data.budget_reached_on', now()->addDay()->toDateString());
});

it('records forecasts nightly and judges them on what really happened', function (): void {
    $this->travelTo(today()->addHour());
    $madeOn = now()->toDateString();

    $this->artisan('super-admin:record-forecasts')->assertSuccessful();
    $this->artisan('super-admin:record-forecasts')->assertSuccessful();

    expect(Forecast::query()->whereDate('made_on', $madeOn)->count())->toBe(60)
        ->and(Forecast::query()->whereNotNull('actual')->count())->toBe(0);

    $this->travel(8)->days();
    $this->artisan('super-admin:record-forecasts')->assertSuccessful();

    $nextDay = Forecast::query()->where('kind', ForecastKind::Spend)->whereDate('made_on', $madeOn)->whereDate('target_date', now()->subDays(7)->toDateString())->sole();

    expect($nextDay->actual)->toBe(0)
        ->and(Forecast::query()->whereDate('made_on', $madeOn)->whereNotNull('actual')->count())->toBe(14)
        ->and(Forecast::query()->whereDate('made_on', now()->toDateString())->whereNotNull('actual')->count())->toBe(0);

    $this->headers = superAdminHeaders($this->admin);
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/accuracy', $this->headers)->assertOk()
        ->assertJsonPath('data.recorded.2.kind', 'spend')
        ->assertJsonPath('data.recorded.2.days_ahead', 1)
        ->assertJsonPath('data.recorded.2.samples', 1)
        ->assertJsonPath('data.recorded.3.days_ahead', 7)
        ->assertJsonPath('data.recorded.3.samples', 1);
});

it('breaks economics down by day, model, feature and customer, and forecasts margin and accuracy', function (): void {
    AiCallEvent::query()->create(['occurred_at' => now(), 'workspace_id' => $this->free->id, 'feature' => 'orb', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude', 'status' => 'ok', 'latency_ms' => 900, 'provider_cost_usd' => 0.5, 'price_status' => 'verified']);

    $this->getJson('/api/super-admin/v1/intelligence/economics/timeseries?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('data.6.ai_cost_cents', 1650);
    $this->getJson('/api/super-admin/v1/intelligence/economics/models', $this->headers)->assertOk()->assertJsonPath('data.0.cost_cents', 1650);
    $this->getJson('/api/super-admin/v1/intelligence/economics/features', $this->headers)->assertOk()->assertJsonPath('data.0.feature', 'orb');
    $this->getJson("/api/super-admin/v1/intelligence/economics/customers/{$this->paying->id}", $this->headers)->assertOk()->assertJsonPath('data.revenue_cents', 3000)->assertJsonPath('data.ai_cost_cents', 450);
    $this->getJson('/api/super-admin/v1/intelligence/economics/credit-utilization', $this->headers)->assertOk();
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/margin?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data');
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/accuracy', $this->headers)->assertOk()->assertJsonStructure(['data' => ['revenue', 'spend']]);
    $this->getJson('/api/super-admin/v1/intelligence/risks/abuse', $this->headers)->assertOk();
});

it('simulates pricing and routing without changing anything', function (): void {
    $plan = Plan::query()->where('slug', 'team')->firstOrFail();
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);
    AiCallEvent::query()->create(['occurred_at' => now(), 'workspace_id' => $this->paying->id, 'feature' => 'orb', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude', 'status' => 'ok', 'input_tokens' => 1_000_000, 'output_tokens' => 1_000_000, 'provider_cost_usd' => 18, 'price_status' => 'verified']);

    $this->postJson('/api/super-admin/v1/intelligence/simulate/pricing', ['plans' => [['plan_id' => $plan->id, 'price_monthly' => 4000]]], $this->headers)
        ->assertOk()->assertJsonPath('data.customers', 1)->assertJsonPath('data.change.revenue_cents', 1000)->assertJsonPath('data.customers_paying_more', 1);
    $this->postJson('/api/super-admin/v1/intelligence/simulate/routing', ['from_provider' => 'anthropic', 'from_model' => 'claude', 'to_provider' => 'groq', 'to_model' => 'llama'], $this->headers)
        ->assertOk()->assertJsonPath('data.projected_cost_usd', 2)->assertJsonPath('data.saving_usd', 16);

    expect($plan->refresh()->price_monthly)->toBe(3000);
});

it('switches price enforcement and unpriced billing without a deploy', function (): void {
    $owner = superAdmin(SuperAdminRole::Owner);
    $headers = superAdminHeaders($owner);

    $this->putJson('/api/super-admin/v1/intelligence/spend-controls', stepUp($owner, ['price_enforcement' => 'enforce', 'unpriced_fallback_mode' => 'flat']), $headers)
        ->assertOk()->assertJsonPath('data.price_enforcement', 'enforce')->assertJsonPath('data.unpriced_fallback_mode', 'flat');
    $this->putJson('/api/super-admin/v1/intelligence/spend-controls', stepUp($owner, ['price_enforcement' => 'sometimes']), $headers)->assertUnprocessable();

    config()->set('ai.pricing.price_enforcement', 'warn');
    resolve(BillingSettings::class)->apply();

    expect(PriceEnforcement::current())->toBe(PriceEnforcement::Enforce)->and(config('ai.pricing.unpriced_fallback.mode'))->toBe('flat');
});

it('shows live operations, changes spend controls and pauses one workspace', function (): void {
    $owner = superAdmin(SuperAdminRole::Owner);
    $headers = superAdminHeaders($owner);

    $this->getJson('/api/super-admin/v1/intelligence/live', $headers)->assertOk()->assertJsonCount(60, 'data.spend_by_minute');
    $this->putJson('/api/super-admin/v1/intelligence/spend-controls', stepUp($owner, ['kill_switch' => 'free_and_trial', 'platform_daily_budget_usd' => 250]), $headers)
        ->assertOk()->assertJsonPath('data.kill_switch', 'free_and_trial')->assertJsonPath('data.platform_daily_budget_usd', 250);

    $this->postJson("/api/super-admin/v1/intelligence/workspaces/{$this->free->id}/throttle", ['hours' => 2, 'reason' => 'Burning credits in a loop'], $headers)->assertOk();
    expect(fn () => resolve(CostGuard::class)->assertCanStart($this->free))->toThrow(CostLimitReached::class);
    $this->getJson('/api/super-admin/v1/intelligence/spend-controls', $headers)->assertOk()->assertJsonPath('data.throttled_workspaces.0.workspace_id', $this->free->id);

    $this->deleteJson("/api/super-admin/v1/intelligence/workspaces/{$this->free->id}/throttle", ['reason' => 'The loop is fixed now'], $headers)->assertOk();
    $this->getJson('/api/super-admin/v1/intelligence/spend-controls', $headers)->assertOk()->assertJsonCount(0, 'data.throttled_workspaces');
});

it('runs an experiment that gives each workspace one fixed variant and compares them', function (): void {
    $owner = superAdmin(SuperAdminRole::Owner);
    $headers = superAdminHeaders($owner);
    $id = $this->postJson('/api/super-admin/v1/intelligence/experiments', ['key' => 'trial-credits', 'name' => 'More trial credits', 'variants' => [['key' => 'control', 'weight' => 1, 'settings' => ['credits' => 500]], ['key' => 'more', 'weight' => 1, 'settings' => ['credits' => 2000]]]], $headers)->assertCreated()->json('data.id');
    $this->postJson('/api/super-admin/v1/intelligence/experiments', ['key' => 'one-variant', 'name' => 'Bad', 'variants' => [['key' => 'only', 'weight' => 1]]], $headers)->assertUnprocessable();

    $experiments = resolve(Experiments::class);
    expect($experiments->setting('trial-credits', $this->paying->id, 'credits', 100))->toBe(100);

    $this->postJson("/api/super-admin/v1/intelligence/experiments/{$id}/start", ['reason' => 'Testing trial generosity'], $headers)->assertOk()->assertJsonPath('data.status', 'running');
    $first = $experiments->setting('trial-credits', $this->paying->id, 'credits', 100);
    expect($first)->toBeIn([500, 2000])->and($experiments->setting('trial-credits', $this->paying->id, 'credits', 100))->toBe($first);

    $this->getJson("/api/super-admin/v1/intelligence/experiments/{$id}", $headers)->assertOk()->assertJsonPath('data.results.0.workspaces', 1)->assertJsonPath('data.results.0.paying', 1);
    $this->postJson("/api/super-admin/v1/intelligence/experiments/{$id}/stop", ['reason' => 'Enough data gathered'], $headers)->assertOk();
    expect($experiments->setting('trial-credits', $this->paying->id, 'credits', 100))->toBe(100);
});

it('answers a question through the analyst and shows the weekly briefing', function (): void {
    Notification::fake();
    config()->set('model_operations.analyst.model', 'analyst-test');
    ModelCatalog::query()->create(['slug' => 'analyst-test', 'display_name' => 'Analyst', 'brand' => 'anthropic', 'is_active' => true])
        ->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    AdminAnalystAgent::fake(['Margin is 45% this month.']);

    $this->postJson('/api/super-admin/v1/intelligence/analyst', ['question' => 'How is our margin?'], $this->headers)->assertOk()->assertJsonPath('data.answer', 'Margin is 45% this month.');
    $this->getJson('/api/super-admin/v1/intelligence/briefing', $this->headers)->assertOk()->assertJsonStructure(['data' => ['revenue', 'economics', 'forecast_accuracy', 'losing_money']]);

    config()->set('super_admin_alerts.recipients.mail', ['ops@example.com']);
    $this->artisan('super-admin:weekly-briefing')->assertSuccessful();
    Notification::assertSentOnDemand(WeeklyBriefingMessage::class);
});

it('lets the analyst read the open recommendations and run both simulations, changing nothing', function (): void {
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);
    AiCallEvent::query()->create(['occurred_at' => now(), 'workspace_id' => $this->paying->id, 'feature' => 'orb', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude', 'status' => 'ok', 'input_tokens' => 1_000_000, 'output_tokens' => 1_000_000, 'provider_cost_usd' => 18, 'price_status' => 'verified']);
    $tools = collect(new AdminAnalystAgent()->tools())->keyBy(fn (object $tool): string => $tool->name());

    expect((string) $tools['recommendations']->handle(new Request([])))->toBe('There are no open recommendations.');
    $this->artisan('super-admin:recommend')->assertSuccessful();
    expect((string) $tools['recommendations']->handle(new Request([])))->toContain('"kind"');

    expect(json_decode((string) $tools['simulate']->handle(new Request(['kind' => 'pricing', 'plan' => 'team', 'price_monthly' => 4000])), true)['change']['revenue_cents'])->toBe(1000)
        ->and(json_decode((string) $tools['simulate']->handle(new Request(['kind' => 'routing', 'from_provider' => 'anthropic', 'from_model' => 'claude', 'to_provider' => 'groq', 'to_model' => 'llama'])), true)['saving_usd'])->toEqual(16)
        ->and((string) $tools['simulate']->handle(new Request(['kind' => 'pricing', 'plan' => 'nope', 'price_monthly' => 1])))->toBe('There is no plan with that slug.')
        ->and(Plan::query()->where('slug', 'team')->value('price_monthly'))->toBe(3000);
});

it('suggests a cheaper model for a costly internal feature and prompt caching for a model that barely caches', function (): void {
    $cheap = ModelCatalog::query()->create(['slug' => 'everyday', 'display_name' => 'Everyday', 'brand' => 'groq', 'is_active' => true, 'cost_tier' => 1]);
    $cheap->routes()->create(['execution_provider' => 'groq', 'execution_model_id' => 'llama', 'priority' => 0, 'is_enabled' => true]);
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 0.1, 'output_per_mtok' => 0.2, 'source' => 'provider_list', 'status' => 'verified']);
    ModelCatalog::query()->create(['slug' => 'premium', 'display_name' => 'Premium', 'brand' => 'anthropic', 'is_active' => true, 'cost_tier' => 3])
        ->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-big', 'priority' => 0, 'is_enabled' => true]);
    AiCallEvent::query()->create(['occurred_at' => now()->subDay(), 'feature' => 'agent_scoring', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude-big', 'status' => 'ok', 'input_tokens' => 6_000_000, 'cache_read_tokens' => 0, 'output_tokens' => 100_000, 'provider_cost_usd' => 30, 'price_status' => 'verified']);

    $this->artisan('super-admin:recommend')->assertSuccessful();

    expect(AdminRecommendation::query()->where('kind', 'internal_feature')->sole()->data)->toMatchArray(['feature' => 'agent_scoring', 'route' => 'anthropic:claude-big', 'target' => 'Everyday'])
        ->and(AdminRecommendation::query()->where('kind', 'prompt_cache')->sole()->data['cache_hit_rate'])->toBe(0);
});

it('limits a money-losing model to the cheapest plan it pays on, and pauses a free workspace that costs money for three days', function (): void {
    $owner = superAdmin(SuperAdminRole::Owner);
    $headers = superAdminHeaders($owner);
    $model = ModelCatalog::query()->create(['slug' => 'pricey', 'display_name' => 'Pricey', 'brand' => 'anthropic', 'is_active' => true]);
    Plan::factory()->create(['slug' => 'pro', 'price_monthly' => 9000]);
    $loss = AdminRecommendation::query()->create(['fingerprint' => 'model_margin:pricey', 'kind' => 'model_margin', 'title' => 'Model pricey loses money', 'detail' => '-', 'status' => 'open', 'last_seen_at' => now(), 'data' => ['slug' => 'pricey', 'plans' => [
        ['plan' => 'team', 'revenue_usd' => 0.01, 'margin_usd' => -0.02],
        ['plan' => 'pro', 'revenue_usd' => 0.05, 'margin_usd' => 0.02],
    ]]]);

    $this->postJson("/api/super-admin/v1/intelligence/recommendations/{$loss->id}/apply", stepUp($owner), $headers)->assertOk();
    expect($model->refresh()->min_plan_id)->toBe(Plan::query()->where('slug', 'pro')->value('id'));

    $this->artisan('super-admin:recommend')->assertSuccessful();
    $margin = AdminRecommendation::query()->where('kind', 'margin')->sole();
    $this->postJson("/api/super-admin/v1/intelligence/recommendations/{$margin->id}/apply", stepUp($owner), $headers)->assertOk();
    expect(CarbonImmutable::parse(Cache::get("spend-controls:throttle:{$this->free->id}"))->isAfter(now()->addDays(2)))->toBeTrue();
});

it('narrows ai calls by model, time and cost', function (): void {
    foreach ([['big', 2.5, 1], ['big', 0.01, 1], ['big', 3, 72], ['small', 4, 1]] as [$model, $cost, $hoursAgo]) {
        AiCallEvent::query()->create(['feature' => 'drafting', 'kind' => 'text', 'provider' => 'anthropic', 'status' => 'ok', 'price_status' => 'verified', 'model' => $model, 'provider_cost_usd' => $cost, 'occurred_at' => now()->subHours($hoursAgo)]);
    }

    $this->getJson('/api/super-admin/v1/intelligence/calls?'.http_build_query(['model' => 'big', 'min_cost_usd' => 1, 'from' => now()->subDay()->toIso8601String()]), $this->headers)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.model', 'big');
});
