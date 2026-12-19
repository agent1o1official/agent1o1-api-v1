<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Ai\ModelPriceStatus;
use App\Enums\Ai\PriceEnforcement;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\AdminRecommendation;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelRoute;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Models\Operations\ModelMargins;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Admin\Pricing\MarginFloor;
use App\Services\Integrations\Nodes\Cast;

/**
 * Suggestions worked out from the data: customers who cost more than they pay, prices nobody verified, routes that keep failing, workspaces about to run dry, abuse, prices under the margin floor, models that lose money, free tier and budget overruns.
 *
 * Each has a fingerprint, so refreshing updates rather than repeats it, and
 * a dismissed one stays dismissed. New ones alert super admins. Some can be
 * applied in one click: turning on price enforcement, turning a failing route
 * off, or pausing an abusive workspace's AI use for a day.
 */
final readonly class Recommendations
{
    /** The kinds that can be applied in one click. */
    public const array APPLICABLE = ['price_enforcement', 'route', 'abuse'];

    public function __construct(
        private Risks $risks,
        private Forecasts $forecasts,
        private UnitEconomics $economics,
        private MarginFloor $marginFloor,
        private ModelMargins $modelMargins,
        private SpendControls $spendControls,
        private SuperAdminModelService $models,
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

        if (! in_array($kind, self::APPLICABLE, true)) {
            throw new AdminRefused('This recommendation has nothing to apply in one click; act on it, then mark it done.', 409);
        }

        $reason = 'Applied recommendation: '.Cast::string($recommendation->getAttribute('title'));
        $data = $recommendation->data ?? [];

        match ($kind) {
            'price_enforcement' => $this->spendControls->update($actor, ['price_enforcement' => PriceEnforcement::Enforce->value], $reason),
            'route' => $this->disableRoute($actor, Cast::string($data['route_id'] ?? ''), $reason),
            default => $this->spendControls->throttle($actor, Workspace::query()->findOrFail(Cast::string($data['workspace_id'] ?? '')), now()->addDay(), $reason),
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
                $created[] = $this->put("model_margin:{$slug}", 'model_margin', "Model {$slug} loses money on some plans", 'A typical message on it costs more than the plan earns for it. Reprice it, move it to a dearer cost tier, or limit it to higher plans.', ['slug' => $slug, 'worst' => $model['worst'] ?? null]);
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
