<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\Feature;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Plan;
use App\Services\Admin\Revenue\SubscriptionLedger;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;

/**
 * "What if Pro cost $79 for 12,000 credits?" Replays each paying customer's real usage over the last days, as a monthly average, against the plans as they are and as proposed. Nothing is changed.
 *
 * Both sides are worked out the same way, plan price plus overage beyond the
 * allowance, so the comparison is like for like. A customer whose allowance
 * shrinks below what they use is assumed to keep using it and pay overage
 * where the plan offers it; otherwise their use, and its cost, is cut to the
 * allowance. Margin is revenue less the card processor's fee and AI cost.
 */
final readonly class PricingSimulator
{
    public function __construct(private SubscriptionLedger $ledger) {}

    /**
     * Simulate proposed plan prices and allowances.
     *
     * @param  array<string, array{price_monthly?: int, credits_monthly?: int}>  $proposals  keyed by plan id
     *
     * @return array<string, mixed>
     */
    public function simulate(array $proposals, int $days): array
    {
        $scale = 30 / max(1, $days);
        $credits = [];
        $costs = [];

        foreach (CreditTransaction::query()->where('created_at', '>=', now()->subDays($days))->selectRaw('workspace_id, sum(credits) as used')->groupBy('workspace_id')->toBase()->get() as $row) {
            $credits[Cast::string($row->workspace_id ?? '')] = Cast::float($row->used ?? 0) * $scale;
        }

        foreach (ModelUsageDaily::query()->where('date', '>=', now()->subDays($days)->toDateString())->where('own_key', false)->selectRaw('workspace_id, sum(provider_cost_usd) as cost')->groupBy('workspace_id')->toBase()->get() as $row) {
            $costs[Cast::string($row->workspace_id ?? '')] = Cast::float($row->cost ?? 0) * $scale * 100;
        }

        $plans = Plan::query()->get()->keyBy('id');
        $overageCents = config()->float('billing.overage.credit_value_usd') * 100;
        $totals = ['current' => ['revenue_cents' => 0, 'cost_cents' => 0], 'proposed' => ['revenue_cents' => 0, 'cost_cents' => 0]];
        $payMore = 0;
        $overAllowance = 0;
        $customers = 0;

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $plan = $plans->get($row['plan_id']);

            if (! $plan instanceof Plan) {
                continue;
            }

            $customers++;
            $used = $credits[$row['workspace_id']] ?? 0.0;
            $cost = $costs[$row['workspace_id']] ?? 0.0;
            $proposal = $proposals[$plan->id] ?? [];
            $current = $this->bill($row['mrr'], $plan->credits_monthly, $used, $cost, $plan->hasFeature(Feature::CreditOverage), $overageCents);
            $proposedPrice = isset($proposal['price_monthly']) && $row['interval'] === BillingInterval::Monthly->value ? $proposal['price_monthly'] : $row['mrr'];
            $proposed = $this->bill($proposedPrice, $proposal['credits_monthly'] ?? $plan->credits_monthly, $used, $cost, $plan->hasFeature(Feature::CreditOverage), $overageCents);

            $totals['current']['revenue_cents'] += $current['revenue'];
            $totals['current']['cost_cents'] += $current['cost'];
            $totals['proposed']['revenue_cents'] += $proposed['revenue'];
            $totals['proposed']['cost_cents'] += $proposed['cost'];
            $payMore += $proposed['revenue'] > $current['revenue'] ? 1 : 0;
            $overAllowance += $used > ($proposal['credits_monthly'] ?? $plan->credits_monthly) ? 1 : 0;
        }

        foreach (['current', 'proposed'] as $side) {
            $totals[$side]['payment_fees_cents'] = UnitEconomics::paymentFee($totals[$side]['revenue_cents']);
            $totals[$side]['margin_cents'] = $totals[$side]['revenue_cents'] - $totals[$side]['payment_fees_cents'] - $totals[$side]['cost_cents'];
        }

        return [
            'window_days' => $days,
            'customers' => $customers,
            ...$totals,
            'change' => ['revenue_cents' => $totals['proposed']['revenue_cents'] - $totals['current']['revenue_cents'], 'margin_cents' => $totals['proposed']['margin_cents'] - $totals['current']['margin_cents']],
            'customers_paying_more' => $payMore,
            'customers_over_allowance' => $overAllowance,
        ];
    }

    /**
     * Work out one customer's monthly bill and cost on a price and allowance.
     *
     * @return array{revenue: int, cost: int}
     */
    private function bill(int $price, int $allowance, float $used, float $cost, bool $overage, float $overageCents): array
    {
        $beyond = max(0.0, $used - $allowance);

        if ($beyond > 0 && ! $overage) {
            return ['revenue' => $price, 'cost' => (int) round($used > 0 ? $cost * $allowance / $used : 0)];
        }

        return ['revenue' => $price + (int) round($beyond * $overageCents), 'cost' => (int) round($cost)];
    }
}
