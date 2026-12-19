<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Data\Ai\ModelRates;
use App\Enums\Ai\ModelPriceStatus;
use App\Enums\Ai\PriceEnforcement;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\AdminRecommendation;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelRoute;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Models\Operations\ModelMargins;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Admin\Pricing\MarginFloor;
use App\Services\Ai\Catalog\ModelPrices;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Suggestions worked out from the data: customers who cost more than they pay, prices nobody verified, routes that keep failing, workspaces about to run dry, abuse, prices under the margin floor, models that lose money, free tier and budget overruns, internal features on premium models and models that barely use the prompt cache.
 *
 * Each has a fingerprint, so refreshing updates rather than repeats it, and
 * a dismissed one stays dismissed. New ones alert super admins. Some can be
 * applied in one click: turning on price enforcement, turning a failing route
 * off, limiting a money-losing model to the plans it pays on, or pausing the AI
 * use of an abusive workspace, or of one that pays nothing and costs money.
 */
final readonly class Recommendations
{
    /** The kinds that can be applied in one click. */
    public const array APPLICABLE = ['price_enforcement', 'route', 'abuse', 'model_margin', 'margin'];

    /** The calls whose model members choose; every other feature runs on a model the platform picks. */
    private const array MEMBER_FEATURES = ['runtime_turn', 'workflow_step', 'model_trial'];

    public function __construct(
        private Risks $risks,
        private Forecasts $forecasts,
        private UnitEconomics $economics,
        private MarginFloor $marginFloor,
        private ModelMargins $modelMargins,
        private SpendControls $spendControls,
        private SuperAdminModelService $models,
        private ModelPrices $prices,
        private SecurityAlerter $alerter,
        private AdminAudit $audit,
    ) {}

    /** Work them out again, alerting super admins to new ones, getting how many are open. */
    public function refresh(): int
    {
        $created = array_values(array_filter([
            ...$this->margins(),
            ...$this->prices(),
            ...$this->routes(),
            ...$this->creditRunOut(),
            ...$this->abuse(),
            ...$this->marginFloor(),
            ...$this->modelMargin(),
            ...$this->freeTierCost(),
            ...$this->budgetForecast(),
            ...$this->internalFeatures(),
            ...$this->promptCache(),
        ]));

        if ($created !== []) {
            $this->alerter->raise('recommendations_new', sprintf('%d new recommendations: %s', count($created), implode('; ', array_slice($created, 0, 5))), ['titles' => $created]);
        }

        return AdminRecommendation::query()->where('status', 'open')->count();
    }

    /** Dismiss or mark one done. */
    public function decide(SuperAdmin $actor, AdminRecommendation $recommendation, string $status): AdminRecommendation
    {
        $recommendation->update(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => now()]);
        $this->audit->record($actor, "intelligence.recommendation.{$status}", $recommendation, null, ['title' => $recommendation->getAttribute('title')]);

        return $recommendation;
    }

    /**
     * Do what an open recommendation suggests, then mark it done.
     *
     * @throws AdminRefused
     */
    public function apply(SuperAdmin $actor, AdminRecommendation $recommendation): AdminRecommendation
    {
        $kind = Cast::string($recommendation->getAttribute('kind'));

        if ($recommendation->status !== 'open') {
            throw new AdminRefused('Only an open recommendation can be applied.', 409);
        }

        if (! in_array($kind, self::APPLICABLE, true) || ($kind === 'margin' && Cast::int(($recommendation->data ?? [])['revenue_cents'] ?? 0) > 0)) {
            throw new AdminRefused('This recommendation has nothing to apply in one click; act on it, then mark it done.', 409);
        }

        $reason = 'Applied recommendation: '.Cast::string($recommendation->getAttribute('title'));
        $data = $recommendation->data ?? [];

        match ($kind) {
            'price_enforcement' => $this->spendControls->update($actor, ['price_enforcement' => PriceEnforcement::Enforce->value], $reason),
            'route' => $this->disableRoute($actor, Cast::string($data['route_id'] ?? ''), $reason),
            'model_margin' => $this->limitModel($actor, $data, $reason),
            default => $this->spendControls->throttle($actor, Workspace::query()->findOrFail(Cast::string($data['workspace_id'] ?? '')), now()->addDays(max(1, config()->integer('intelligence.recommendations.abuse_pause_days', 3))), $reason),
        };

        return $this->decide($actor, $recommendation, 'done');
    }

    /**
     * Suggest a look at customers who cost more than they pay.
     *
     * @return list<?string>
     */
    private function margins(): array
    {
        return array_map(fn (array $customer): ?string => $this->put('margin:'.Cast::string($customer['workspace_id']), 'margin', 'Workspace '.Cast::string($customer['name'] ?? $customer['workspace_id']).' costs more in AI than it pays', 'Over 30 days it cost '.Cast::int($customer['ai_cost_cents']).' cents in AI against '.Cast::int($customer['revenue_cents']).' cents of revenue. Consider a plan change, a limit, or reaching out.', $customer), $this->risks->list('margin-at-risk'));
    }

    /**
     * Suggest verifying unverified prices, and refusing calls on them while any are left.
     *
     * @return list<?string>
     */
    private function prices(): array
    {
        $unverified = ModelPrice::query()->where('status', '!=', ModelPriceStatus::Verified)->get();
        $created = array_values($unverified->map(fn (ModelPrice $price): ?string => $this->put("price:{$price->provider}:{$price->model_id}", 'price', "Verify the price of {$price->provider} {$price->model_id}", 'Charges use this price, but nobody has confirmed it against the provider\'s list.', ['provider' => $price->provider, 'model_id' => $price->model_id]))->all());

        if ($unverified->isNotEmpty() && PriceEnforcement::current() !== PriceEnforcement::Enforce) {
            $created[] = $this->put('price_enforcement', 'price_enforcement', 'Refuse calls on prices nobody verified', sprintf('%d model prices are unverified and price enforcement is "%s", so calls on them run at a price that may be wrong.', $unverified->count(), PriceEnforcement::current()->value), ['unverified' => $unverified->count(), 'current' => PriceEnforcement::current()->value]);
        }

        return $created;
    }

    /**
     * Suggest turning off routes that keep failing.
     *
     * @return list<?string>
     */
    private function routes(): array
    {
        return array_values(ModelRoute::query()->where('failure_count', '>=', 5)->where('is_enabled', true)->get()
            ->map(fn (ModelRoute $route): ?string => $this->put('route:'.$route->id, 'route', 'A model route keeps failing: '.Cast::string($route->getAttribute('execution_provider')).' '.Cast::string($route->getAttribute('execution_model_id')), Cast::int($route->getAttribute('failure_count')).' failures. Check its provider, or turn the route off.', ['route_id' => $route->id]))->all());
    }

    /**
     * Suggest a heads-up to workspaces about to run out of credits.
     *
     * @return list<?string>
     */
    private function creditRunOut(): array
    {
        return array_map(fn (array $workspace): ?string => $this->put('credits:'.$workspace['workspace_id'], 'credits', "{$workspace['name']} runs out of credits in about {$workspace['days_left']} days", 'At its recent rate. A heads-up or an upgrade offer may help.', $workspace), $this->forecasts->creditRunOut(3));
    }

    /**
     * Suggest pausing workspaces that pay nothing but use a lot.
     *
     * @return list<?string>
     */
    private function abuse(): array
    {
        return array_map(fn (array $workspace): ?string => $this->put('abuse:'.Cast::string($workspace['workspace_id']), 'abuse', 'Workspace '.Cast::string($workspace['name'] ?? $workspace['workspace_id']).' pays nothing but uses a lot of AI', sprintf('%d calls costing $%.2f in the last 7 days, %.0f%% failed. Pausing it for a day stops the spend while you look.', Cast::int($workspace['calls']), Cast::float($workspace['cost_usd']), Cast::float($workspace['failure_rate']) * 100), $workspace), $this->risks->list('abuse'));
    }

    /**
     * Suggest repricing what is on sale under the margin floor.
     *
     * @return list<?string>
     */
    private function marginFloor(): array
    {
        return array_map(fn (array $breach): ?string => $this->put("margin_floor:{$breach['item']}:".($breach['interval'] ?? 'pack'), 'margin_floor', sprintf('%s%s is under the margin floor', $breach['item'], $breach['interval'] === null ? '' : " ({$breach['interval']})"), sprintf('After card fees and what its credits can cost it keeps %.0f%%, under the %.0f%% floor. Raise the price or lower the credits.', $breach['margin_rate'] * 100, $breach['floor'] * 100), $breach), $this->marginFloor->onSaleBreaches());
    }

    /**
     * Suggest a look at active models that lose money on a typical message.
     *
     * @return list<?string>
     */
    private function modelMargin(): array
    {
        $created = [];

        foreach ($this->modelMargins->report(config()->integer('billing.margin_floor.lifetime_months', 36))['models'] as $model) {
            if (($model['status'] ?? null) === 'loss') {
                $slug = Cast::string($model['slug'] ?? '');
                $created[] = $this->put("model_margin:{$slug}", 'model_margin', "Model {$slug} loses money on some plans", 'A typical message on it costs more than the plan earns for it. Reprice it, move it to a dearer cost tier, or limit it to the plans it pays on.', ['slug' => $slug, 'worst' => $model['worst'] ?? null, 'plans' => $model['plans'] ?? []]);
            }
        }

        return $created;
    }

    /**
     * Suggest tightening the free tier when its AI cost passes its budget over a month.
     *
     * @return list<?string>
     */
    private function freeTierCost(): array
    {
        $daily = config('billing.guardrails.free_tier_daily_budget_usd');
        $free = array_find($this->economics->plans(30), fn (array $plan): bool => $plan['plan'] === 'free');

        if (! is_numeric($daily) || (float) $daily <= 0 || $free === null || $free['ai_cost_cents'] <= (float) $daily * 30 * 100) {
            return [];
        }

        return [$this->put('free_tier_cost:'.now()->format('Y-m'), 'free_tier_cost', 'The free tier costs more than its budget', sprintf('Free workspaces cost $%.2f in AI over 30 days against a budget of $%.2f. Lower free credits or the free tier budget.', $free['ai_cost_cents'] / 100, (float) $daily * 30), $free)];
    }

    /**
     * Suggest action when the projected daily AI spend passes the platform budget.
     *
     * @return list<?string>
     */
    private function budgetForecast(): array
    {
        $budget = config('billing.guardrails.platform_daily_budget_usd');
        $projected = array_column($this->forecasts->aiSpend(7)['projected'], 'value');
        $peak = $projected === [] ? 0 : max($projected);

        if (! is_numeric($budget) || (float) $budget <= 0 || $peak <= (float) $budget * 100) {
            return [];
        }

        return [$this->put('budget_forecast:'.now()->toDateString(), 'budget_forecast', 'AI spend is heading past the daily budget', sprintf('The next 7 days peak at $%.2f a day against a $%.2f budget, which would pause usage. Raise the budget or cut costs.', $peak / 100, (float) $budget), ['peak_cents' => $peak, 'budget_usd' => (float) $budget])];
    }

    /**
     * Suggest moving an internal feature off a premium model when it spends a lot there.
     *
     * @return list<?string>
     */
    private function internalFeatures(): array
    {
        $threshold = config()->float('intelligence.recommendations.internal_feature_usd', 20);
        $cheapest = $this->cheapestEverydayModel();

        if ($cheapest === null) {
            return [];
        }

        $tiers = [];

        foreach (ModelRoute::query()->with('modelCatalog')->get() as $route) {
            $tiers["{$route->execution_provider}:{$route->execution_model_id}"] = $route->modelCatalog->cost_tier ?? 1;
        }

        $rows = AiCallEvent::query()->toBase()->where('occurred_at', '>=', now()->subDays(7))->whereNotIn('feature', self::MEMBER_FEATURES)->where('own_key', false)
            ->selectRaw('feature, provider, model, sum(provider_cost_usd) as cost, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
            ->groupBy('feature', 'provider', 'model')->get();
        $created = [];

        foreach ($rows as $row) {
            $route = Cast::string($row->provider).':'.Cast::string($row->model);
            $cost = Cast::float($row->cost);

            if (($tiers[$route] ?? 1) < 2 || $cost < $threshold) {
                continue;
            }

            $saving = max(0, $cost - (Cast::int($row->input_tokens) / 1_000_000 * $cheapest['input'] + Cast::int($row->output_tokens) / 1_000_000 * $cheapest['output']));
            $feature = Cast::string($row->feature);
            $created[] = $this->put("internal_feature:{$feature}:{$route}", 'internal_feature', sprintf('The %s feature spent $%.2f this week on a premium model', str_replace('_', ' ', $feature), $cost), sprintf('Moving it to %s would have cost about $%.2f less. Try it on the routing simulator and the agent tests before switching.', $cheapest['label'], $saving), ['feature' => $feature, 'route' => $route, 'cost_usd' => round($cost, 2), 'saving_usd' => round($saving, 2), 'target' => $cheapest['label']]);
        }

        return $created;
    }

    /**
     * Suggest prompt caching for models that read a lot of input but little of it from the cache.
     *
     * @return list<?string>
     */
    private function promptCache(): array
    {
        $minimum = config()->float('intelligence.recommendations.cache_hit_rate', 0.1);
        $rows = AiCallEvent::query()->toBase()->where('occurred_at', '>=', now()->subDays(7))->where('own_key', false)
            ->selectRaw('provider, model, sum(input_tokens) as input_tokens, sum(cache_read_tokens) as cache_read_tokens, sum(provider_cost_usd) as cost')
            ->groupBy('provider', 'model')->get();
        $created = [];

        foreach ($rows as $row) {
            $input = Cast::int($row->input_tokens);
            $rate = $input > 0 ? Cast::int($row->cache_read_tokens) / $input : 0.0;
            $cost = Cast::float($row->cost);

            if ($input < 5_000_000 || $rate >= $minimum || $cost < 5) {
                continue;
            }

            $route = Cast::string($row->provider).':'.Cast::string($row->model);
            $created[] = $this->put("prompt_cache:{$route}", 'prompt_cache', sprintf('%s serves only %d%% of input from the prompt cache', $route, round($rate * 100)), sprintf('It read %s input tokens this week for $%.2f. Caching instructions and tool definitions usually cuts input cost by half or more on agent loops.', number_format($input), $cost), ['route' => $route, 'input_tokens' => $input, 'cache_hit_rate' => round($rate, 4), 'cost_usd' => round($cost, 2)]);
        }

        return $created;
    }

    /**
     * Get the cheapest active everyday model (cost tier 1) the platform has a price for.
     *
     * @return ?array{label: string, input: float, output: float}
     */
    private function cheapestEverydayModel(): ?array
    {
        $best = null;

        foreach (ModelRoute::query()->where('is_enabled', true)->whereHas('modelCatalog', fn (Builder $query) => $query->where('is_active', true)->where('cost_tier', 1))->with('modelCatalog')->get() as $route) {
            $rates = $this->prices->for($route->execution_provider, $route->execution_model_id);

            if (! $rates instanceof ModelRates) {
                continue;
            }

            if ($best === null || $rates->input * 3 + $rates->output < $best['input'] * 3 + $best['output']) {
                $best = ['label' => $route->modelCatalog->display_name, 'input' => $rates->input, 'output' => $rates->output];
            }
        }

        return $best;
    }

    /**
     * Limit a money-losing model to the cheapest plan it still pays on.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    private function limitModel(SuperAdmin $actor, array $data, string $reason): void
    {
        $profitable = array_values(array_filter(Cast::rows($data['plans'] ?? []), fn (array $plan): bool => Cast::float($plan['margin_usd'] ?? -1) >= 0));
        usort($profitable, fn (array $a, array $b): int => Cast::float($a['revenue_usd'] ?? 0) <=> Cast::float($b['revenue_usd'] ?? 0));
        $plan = Plan::query()->where('slug', Cast::string($profitable[0]['plan'] ?? ''))->first();

        if (! $plan instanceof Plan) {
            throw new AdminRefused('No plan pays for this model; reprice it instead.', 409);
        }

        $this->models->update($actor, ModelCatalog::query()->where('slug', Cast::string($data['slug'] ?? ''))->firstOrFail(), ['min_plan_id' => $plan->id], $reason);
    }

    /** Turn a failing route off. */
    private function disableRoute(SuperAdmin $actor, string $routeId, string $reason): void
    {
        $route = ModelRoute::query()->findOrFail($routeId);
        $this->models->updateRoute($actor, ModelCatalog::query()->findOrFail(Cast::string($route->getAttribute('model_catalog_id'))), $route, ['is_enabled' => false], $reason);
    }

    /**
     * Save one, keeping a decision already made, getting its title when it is new.
     *
     * @param  array<string, mixed>  $data
     */
    private function put(string $fingerprint, string $kind, string $title, string $detail, array $data): ?string
    {
        $existing = AdminRecommendation::query()->where('fingerprint', $fingerprint)->first();

        if ($existing instanceof AdminRecommendation) {
            $existing->update(['title' => $title, 'detail' => $detail, 'data' => $data, 'last_seen_at' => now()]);

            return null;
        }

        AdminRecommendation::query()->create(['fingerprint' => $fingerprint, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'data' => $data, 'status' => 'open', 'last_seen_at' => now()]);

        return $title;
    }
}
