<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\Feature;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanLimit;
use Carbon\CarbonImmutable;
use Database\Factories\Billing\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A plan a workspace can be on: its prices, monthly credits, limits and features.
 *
 * Prices are in cents. A limit of -1, or one left out, means unlimited.
 *
 * @property array<string, int|float> $limits
 * @property array<string, bool> $features
 * @property ?list<string> $enabled_intervals
 * @property ?CarbonImmutable $archived_at
 */
#[Fillable([
    'name', 'slug', 'description', 'tier', 'price_monthly', 'price_quarterly', 'price_yearly', 'price_lifetime',
    'credits_monthly', 'limits', 'features', 'enabled_intervals', 'trial_days', 'stripe_product_id',
    'stripe_price_id_monthly', 'stripe_price_id_quarterly', 'stripe_price_id_yearly', 'stripe_price_id_lifetime',
    'razorpay_plan_id_monthly', 'razorpay_plan_id_quarterly', 'razorpay_plan_id_yearly',
    'badge', 'is_active', 'is_public', 'sort_order', 'archived_at',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'tier' => null,
        'enabled_intervals' => null,
        'badge' => null,
        'archived_at' => null,
    ];

    /** Get the plan a workspace without a paid plan falls back to, or null for unlimited. */
    public static function default(): ?self
    {
        $slug = config('billing.default_plan');

        return is_string($slug) ? self::query()->where('slug', $slug)->where('is_active', true)->first() : null;
    }

    /**
     * Get the plan's subscriptions.
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Determine whether the plan turns a feature on. */
    public function hasFeature(Feature $feature): bool
    {
        return (bool) ($this->features[$feature->value] ?? false);
    }

    /** Get the plan's cap on something, or null for unlimited. */
    public function limit(PlanLimit $limit): ?int
    {
        $value = $this->limits[$limit->value] ?? -1;

        return $value < 0 ? null : (int) $value;
    }

    /** Get the credits a trial starts with: the plan's trial_credits limit, or its monthly credits. */
    public function trialCredits(): int
    {
        $value = $this->limits['trial_credits'] ?? null;

        return is_numeric($value) && $value >= 0 ? (int) $value : $this->credits_monthly;
    }

    /** Get the most AI spend a day, in dollars, or null for no cap. */
    public function aiCostDailyUsd(): ?float
    {
        return $this->positiveLimit('ai_cost_daily_usd');
    }

    /** Get the most AI spend over seven days, in dollars, or null for no cap. */
    public function aiCostWeeklyUsd(): ?float
    {
        return $this->positiveLimit('ai_cost_weekly_usd');
    }

    /** Get how many workflow runs may go at once, or null for no cap. */
    public function maxConcurrentRuns(): ?int
    {
        $value = $this->positiveLimit('max_concurrent_runs');

        return $value === null ? null : (int) $value;
    }

    /** Get the most credits one run may use, or null for no cap. */
    public function maxRunCredits(): ?int
    {
        $value = $this->positiveLimit('max_run_credits');

        return $value === null ? null : (int) $value;
    }

    /** Get the share of a period's unused plan credits that carries into the next one, as a percentage. */
    public function creditRolloverPercent(): int
    {
        return min(100, max(0, (int) ($this->limits['credit_rollover_percent'] ?? 0)));
    }

    /** Determine whether the plan is at least as high as another, by tier. */
    public function reaches(self $minimum): bool
    {
        return ($this->tier ?? 0) >= ($minimum->tier ?? 0);
    }

    /** Determine whether moving here from another plan gives the workspace more than it has. */
    public function isUpgradeFrom(self $current): bool
    {
        return $this->credits_monthly > $current->credits_monthly || ($this->tier ?? 0) > ($current->tier ?? 0);
    }

    /** Get the price of an interval, in cents. */
    public function priceFor(BillingInterval $interval): int
    {
        return match ($interval) {
            BillingInterval::Monthly => $this->price_monthly,
            BillingInterval::Quarterly => $this->price_quarterly,
            BillingInterval::Yearly => $this->price_yearly,
            BillingInterval::Lifetime => $this->price_lifetime,
        };
    }

    /** Get the gateway's price or plan id for an interval. */
    public function gatewayPriceId(PaymentGateway $gateway, BillingInterval $interval): ?string
    {
        $column = $interval->gatewayPriceColumn($gateway);
        $value = $column === null ? null : $this->getAttribute($column);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Determine whether the gateway can sell the interval: it has a price id, or, without one, the plan has a price. */
    public function hasPriceOn(PaymentGateway $gateway, BillingInterval $interval): bool
    {
        return $interval->gatewayPriceColumn($gateway) === null
            ? $this->priceFor($interval) > 0
            : $this->gatewayPriceId($gateway, $interval) !== null;
    }

    /** Determine whether the plan allows an interval; no list means all of them. */
    public function enablesInterval(BillingInterval $interval): bool
    {
        return $this->enabled_intervals === null || in_array($interval->value, $this->enabled_intervals, true);
    }

    /**
     * Get the intervals the pricing table shows, whether or not a gateway can take payment.
     *
     * @return list<BillingInterval>
     */
    public function offeredIntervals(): array
    {
        return array_values(array_filter(
            BillingInterval::cases(),
            fn (BillingInterval $interval): bool => $this->is_active
                && $interval->isEnabledGlobally()
                && $this->enablesInterval($interval)
                && $this->priceFor($interval) > 0,
        ));
    }

    /** Get the interval a gateway price or plan id sells, if this plan has it now or had it before a price change. */
    public function intervalForGatewayPrice(PaymentGateway $gateway, string $priceId): ?BillingInterval
    {
        foreach (BillingInterval::cases() as $interval) {
            if ($this->gatewayPriceId($gateway, $interval) === $priceId) {
                return $interval;
            }
        }

        return PlanPriceHistory::query()->where('plan_id', $this->id)->where('gateway', $gateway)->where('price_id', $priceId)->first()?->interval;
    }

    /** Determine whether the plan is on sale on an interval through a gateway. */
    public function isSoldOn(BillingInterval $interval, PaymentGateway $gateway): bool
    {
        return in_array($interval, $this->offeredIntervals(), true) && $this->hasPriceOn($gateway, $interval);
    }

    /** Find the plan a gateway price or plan id belongs to, including one it sold at before a price change. */
    public static function findByGatewayPrice(PaymentGateway $gateway, string $priceId): ?self
    {
        $columns = array_values(array_filter(array_map(
            fn (BillingInterval $interval): ?string => $interval->gatewayPriceColumn($gateway),
            BillingInterval::cases(),
        )));

        return self::query()->whereAny($columns, $priceId)->first()
            ?? PlanPriceHistory::query()->with('plan')->where('gateway', $gateway)->where('price_id', $priceId)->first()?->plan;
    }

    /** Read a positive number from the plan's limits, or null. */
    private function positiveLimit(string $key): ?float
    {
        $value = $this->limits[$key] ?? null;

        return is_numeric($value) && $value > 0 ? (float) $value : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'features' => 'array',
            'enabled_intervals' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }
}
