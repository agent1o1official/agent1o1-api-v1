<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Enums\Billing\BillingInterval;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditPackDefinition;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Plan;
use App\Services\Admin\Intelligence\UnitEconomics;
use App\Services\Integrations\Nodes\Cast;

/**
 * Keep every price on sale above the margin floor: what is left of the price after the card fee and what its credits can cost.
 *
 * A credit costs what the platform paid providers per credit used over the
 * last 30 days, or at most billing.credit_value_usd before there is enough
 * usage to tell. Free prices are never checked.
 *
 * @phpstan-type Margin array{item: string, interval: ?string, price_cents: int, credits: int, cost_cents: int, margin_rate: float, floor: float}
 */
final readonly class MarginFloor
{
    /** Fewer credits used than this over the window are too few to price a credit from. */
    private const int MINIMUM_CREDITS_OBSERVED = 10_000;

    /** Determine whether the floor is checked. */
    public function enabled(): bool
    {
        return config()->boolean('billing.margin_floor.enabled', true);
    }

    /** Get the lowest margin allowed, as a share of the price. */
    public function floor(): float
    {
        return config()->float('billing.margin_floor.rate', 0.3);
    }

    /** Get what one credit costs the platform, in cents. */
    public function costPerCreditCents(): float
    {
        $ceiling = config()->float('billing.credit_value_usd', 0.005) * 100;
        $credits = Cast::float(CreditTransaction::query()->where('created_at', '>=', now()->subDays(30))->sum('credits'));

        if ($credits < self::MINIMUM_CREDITS_OBSERVED) {
            return $ceiling;
        }

        $cost = Cast::float(ModelUsageDaily::query()->where('date', '>=', now()->subDays(30)->toDateString())->where('own_key', false)->sum('provider_cost_usd')) * 100;

        return min($ceiling, $cost / $credits);
    }

    /**
     * Work out the margin on a price for a number of credits.
     *
     * @return Margin
     */
    public function margin(string $item, ?string $interval, int $priceCents, int $credits): array
    {
        $cost = (int) ceil($credits * $this->costPerCreditCents());
        $net = $priceCents - UnitEconomics::paymentFee($priceCents);

        return ['item' => $item, 'interval' => $interval, 'price_cents' => $priceCents, 'credits' => $credits, 'cost_cents' => $cost, 'margin_rate' => $priceCents > 0 ? round(($net - $cost) / $priceCents, 4) : 0.0, 'floor' => $this->floor()];
    }

    /**
     * Get a plan's prices that fall under the floor, with changes not yet saved laid over it.
     *
     * @param  array<string, mixed>  $changes
     *
     * @return list<Margin>
     */
    public function planBreaches(Plan $plan, array $changes = []): array
    {
        $creditsMonthly = isset($changes['credits_monthly']) && is_numeric($changes['credits_monthly']) ? (int) $changes['credits_monthly'] : $plan->credits_monthly;
        $breaches = [];

        foreach (BillingInterval::cases() as $interval) {
            $key = "price_{$interval->value}";
            $price = isset($changes[$key]) && is_numeric($changes[$key]) ? (int) $changes[$key] : $plan->priceFor($interval);

            if ($price <= 0) {
                continue;
            }

            $months = $interval->months() ?? max(1, config()->integer('billing.margin_floor.lifetime_months', 36));
            $margin = $this->margin(is_string($changes['slug'] ?? null) ? $changes['slug'] : $plan->slug, $interval->value, $price, $creditsMonthly * $months);

            if ($margin['margin_rate'] < $margin['floor']) {
                $breaches[] = $margin;
            }
        }

        return $breaches;
    }

    /**
     * Get a pack's price if it falls under the floor.
     *
     * @return ?Margin
     */
    public function packBreach(string $key, int $priceCents, int $credits): ?array
    {
        if ($priceCents <= 0) {
            return null;
        }

        $margin = $this->margin($key, null, $priceCents, $credits);

        return $margin['margin_rate'] < $margin['floor'] ? $margin : null;
    }

    /**
     * Refuse plan changes that would put a price under the floor.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws AdminRefused
     */
    public function guardPlan(Plan $plan, array $changes): void
    {
        if ($this->enabled() && ($breaches = $this->planBreaches($plan, $changes)) !== []) {
            throw $this->refusal($breaches);
        }
    }

    /**
     * Refuse a pack price under the floor.
     *
     * @throws AdminRefused
     */
    public function guardPack(string $key, int $priceCents, int $credits): void
    {
        if ($this->enabled() && ($breach = $this->packBreach($key, $priceCents, $credits)) !== null) {
            throw $this->refusal([$breach]);
        }
    }

    /**
     * Get everything on sale that falls under the floor.
     *
     * @return list<Margin>
     */
    public function onSaleBreaches(): array
    {
        $breaches = [];

        foreach (Plan::query()->where('is_active', true)->get() as $plan) {
            array_push($breaches, ...$this->planBreaches($plan));
        }

        foreach (CreditPackDefinition::query()->where('is_active', true)->get() as $pack) {
            $breach = $this->packBreach($pack->key, $pack->price_cents, $pack->credits);

            if ($breach !== null) {
                $breaches[] = $breach;
            }
        }

        return $breaches;
    }

    /**
     * Build the refusal that names each price under the floor.
     *
     * @param  non-empty-list<Margin>  $breaches
     */
    private function refusal(array $breaches): AdminRefused
    {
        $names = array_map(fn (array $breach): string => sprintf('%s%s at %d%%', $breach['item'], $breach['interval'] === null ? '' : " ({$breach['interval']})", (int) round($breach['margin_rate'] * 100)), $breaches);

        return new AdminRefused(sprintf('This leaves a margin under the %d%% floor: %s.', (int) round($this->floor() * 100), implode(', ', $names)), 422, ['margin_floor' => $breaches]);
    }
}
