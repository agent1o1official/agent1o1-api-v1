<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Enums\Billing\BillingInterval;
use App\Models\Billing\CreditPackDefinition;
use App\Models\Billing\Plan;
use App\Models\Billing\PricingCoupon;
use App\Services\Admin\Revenue\SubscriptionLedger;

/** The plans side by side with who pays for each and what they are worth, plus packs, codes and the intervals on sale. */
final readonly class PricingOverview
{
    public function __construct(private SubscriptionLedger $ledger, private BillingPolicies $policies) {}

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $paying = collect($this->ledger->payingAt(now()))->groupBy('plan_id');

        return [
            'plans' => array_values(Plan::query()->whereNull('archived_at')->orderBy('sort_order')->get()->map(function (Plan $plan) use ($paying): array {
                $rows = $paying->get($plan->id, collect());

                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'slug' => $plan->slug,
                    'is_active' => $plan->is_active,
                    'is_default' => $plan->slug === config('billing.default_plan'),
                    'prices' => array_combine(array_map(fn (BillingInterval $interval): string => $interval->value, BillingInterval::cases()), array_map($plan->priceFor(...), BillingInterval::cases())),
                    'subscribers' => $rows->count(),
                    'by_interval' => $rows->countBy('interval')->all(),
                    'mrr' => $rows->sum('mrr'),
                ];
            })->all()),
            'packs' => CreditPackDefinition::query()->where('is_active', true)->count(),
            'coupons' => ['active' => PricingCoupon::query()->where('is_active', true)->count(), 'total' => PricingCoupon::query()->count()],
            'intervals' => $this->policies->intervals(),
            'currency' => config('payments.currency', 'usd'),
        ];
    }
}
