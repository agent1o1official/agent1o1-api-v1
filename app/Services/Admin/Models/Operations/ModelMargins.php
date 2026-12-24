<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Operations;

use App\Data\Ai\ModelRates;
use App\Enums\Billing\BillingInterval;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Models\Billing\Plan;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Catalog\ModelPrices;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Whether the credits a model's messages cost are worth more than what the model costs the platform.
 *
 * Each active model the platform pays for has one typical chat message priced
 * and set against what a credit earns on each plan and interval. A lifetime
 * plan is paid once for credits that keep coming, so its price is spread
 * over an assumed number of months. Provider cost only.
 *
 * @phpstan-type Earning array{plan: string, interval: string, usd_per_credit: float}
 * @phpstan-type PlanMargin array{plan: string, interval: string, revenue_usd: float, margin_usd: float, margin_pct: ?float}
 */
final readonly class ModelMargins
{
    /** A margin under this share of revenue is called thin. */
    public const float THIN_MARGIN = 0.2;

    /** The tokens of one typical chat message, the same the model picker's cost hint uses. */
    public const array TYPICAL_TOKENS = ['prompt' => 2000, 'completion' => 500];

    public function __construct(private ModelPrices $prices, private CreditMeter $meter) {}

    /**
     * Report every active model.
     *
     * @return array{lifetime_months: int, tokens: array{prompt: int, completion: int}, plans: list<Earning>, models: list<array<string, mixed>>}
     */
    public function report(int $lifetimeMonths = 36): array
    {
        $earnings = $this->earnings($lifetimeMonths);
        $models = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)->orderBy('priority')])
            ->where('is_active', true)->orderBy('slug')->get();

        return [
            'lifetime_months' => $lifetimeMonths,
            'tokens' => self::TYPICAL_TOKENS,
            'plans' => $earnings,
            'models' => array_values($models->map(fn (ModelCatalog $model): array => $this->forModel($model, $earnings))->all()),
        ];
    }

    /**
     * Preview the margin of a price per million tokens before a model goes live.
     *
     * @param  array{input: float, output: float, cache_read?: ?float, cache_write?: ?float}  $price
     *
     * @return array{credits_per_message: int, provider_cost_usd: float, plans: list<PlanMargin>, worst: ?PlanMargin, status: string}
     */
    public function preview(array $price, int $lifetimeMonths = 36): array
    {
        $cost = $this->messageCost($price['input'], $price['output']);
        $plans = $this->plans($this->meter->estimateMessage(null, null), $cost, $this->earnings($lifetimeMonths));
        $worst = $this->worst($plans);

        return ['credits_per_message' => $this->meter->estimateMessage(null, null), 'provider_cost_usd' => round($cost, 6), 'plans' => $plans, 'worst' => $worst, 'status' => $this->status($worst)];
    }

    /**
     * Get the plan and interval where a credit earns least.
     *
     * @return ?Earning
     */
    public function lowestEarning(int $lifetimeMonths = 36): ?array
    {
        $earnings = $this->earnings($lifetimeMonths);
        usort($earnings, fn (array $a, array $b): int => $a['usd_per_credit'] <=> $b['usd_per_credit']);

        return $earnings[0] ?? null;
    }

    /**
     * Report one model, on its first route the platform pays for.
     *
     * @param  list<Earning>  $earnings
     *
     * @return array<string, mixed>
     */
    private function forModel(ModelCatalog $model, array $earnings): array
    {
        $route = $model->routes->first(fn (ModelRoute $route): bool => ModelCatalogResolver::providerIsConfigured(Cast::string($route->getAttribute('execution_provider'))));
        $base = ['slug' => $model->getAttribute('slug'), 'display_name' => $model->getAttribute('display_name'), 'is_internal' => (bool) $model->getAttribute('is_internal')];

        if (! $route instanceof ModelRoute) {
            return [...$base, 'status' => 'not_paid_by_platform', 'route' => null, 'credits_per_message' => null, 'provider_cost_usd' => null, 'plans' => [], 'worst' => null];
        }

        $provider = Cast::string($route->getAttribute('execution_provider'));
        $modelId = Cast::string($route->getAttribute('execution_model_id'));
        $rates = $this->prices->for($provider, $modelId);
        $credits = $this->meter->estimateMessage($provider, $modelId);
        $cost = $rates instanceof ModelRates ? $this->messageCost($rates->input, $rates->output) : null;
        $plans = $cost === null ? [] : $this->plans($credits, $cost, $earnings);
        $worst = $this->worst($plans);

        return [...$base, 'status' => $rates instanceof ModelRates ? $this->status($worst) : 'unpriced', 'route' => "{$provider}:{$modelId}", 'credits_per_message' => $credits, 'provider_cost_usd' => $cost === null ? null : round($cost, 6), 'plans' => $plans, 'worst' => $worst];
    }

    /** Get what a typical message costs at rates per million tokens. */
    private function messageCost(float $input, float $output): float
    {
        return self::TYPICAL_TOKENS['prompt'] / 1_000_000 * $input + self::TYPICAL_TOKENS['completion'] / 1_000_000 * $output;
    }

    /**
     * Set a message's credits against what they earn on each plan.
     *
     * @param  list<Earning>  $earnings
     *
     * @return list<PlanMargin>
     */
    private function plans(int $credits, float $cost, array $earnings): array
    {
        return array_map(function (array $earning) use ($credits, $cost): array {
            $revenue = $credits * $earning['usd_per_credit'];

            return ['plan' => $earning['plan'], 'interval' => $earning['interval'], 'revenue_usd' => round($revenue, 6), 'margin_usd' => round($revenue - $cost, 6), 'margin_pct' => $revenue > 0 ? round(($revenue - $cost) / $revenue, 4) : null];
        }, $earnings);
    }

    /**
     * Get the plan with the lowest margin.
     *
     * @param  list<PlanMargin>  $plans
     *
     * @return ?PlanMargin
     */
    private function worst(array $plans): ?array
    {
        usort($plans, fn (array $a, array $b): int => $a['margin_usd'] <=> $b['margin_usd']);

        return $plans[0] ?? null;
    }

    /**
     * Name how a margin looks.
     *
     * @param  ?PlanMargin  $worst
     */
    private function status(?array $worst): string
    {
        return match (true) {
            $worst === null => 'no_paid_plan',
            $worst['margin_usd'] < 0 => 'loss',
            $worst['margin_pct'] !== null && $worst['margin_pct'] < self::THIN_MARGIN => 'thin',
            default => 'ok',
        };
    }

    /**
     * Get what one credit earns on each active paid plan and interval.
     *
     * @return list<Earning>
     */
    private function earnings(int $lifetimeMonths): array
    {
        $earnings = [];

        foreach (Plan::query()->where('is_active', true)->whereNull('archived_at')->get() as $plan) {
            $credits = Cast::int($plan->getAttribute('credits_monthly'));

            foreach (BillingInterval::cases() as $interval) {
                $price = $plan->priceFor($interval);

                if ($price <= 0 || $credits <= 0) {
                    continue;
                }

                $months = $interval->months() ?? $lifetimeMonths;
                $earnings[] = ['plan' => Cast::string($plan->getAttribute('slug')), 'interval' => $interval->value, 'usd_per_credit' => round($price / 100 / ($credits * $months), 8)];
            }
        }

        return $earnings;
    }
}
