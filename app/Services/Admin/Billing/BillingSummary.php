<?php

declare(strict_types=1);

namespace App\Services\Admin\Billing;

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;

/** A read-only picture of a workspace's billing; it never opens a usage period, since looking must not write. */
final readonly class BillingSummary
{
    public function __construct(private CreditWallet $wallet) {}

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function of(Workspace $workspace): array
    {
        $plan = $workspace->currentPlan();
        $subscription = $workspace->activeSubscription();
        $period = UsagePeriod::query()->where('workspace_id', $workspace->id)->where('starts_at', '<=', now())->where('ends_at', '>', now())->first();

        return [
            'workspace_id' => $workspace->id,
            'plan' => $plan instanceof Plan ? ['id' => $plan->id, 'name' => $plan->name, 'slug' => $plan->slug] : null,
            'subscription' => $subscription instanceof Subscription ? [
                'gateway' => $subscription->gateway->value,
                'status' => $subscription->status->value,
                'interval' => $subscription->interval?->value,
                'ends_at' => $subscription->ends_at,
                'trial_ends_at' => $subscription->trial_ends_at,
            ] : null,
            'credit_balance' => $this->wallet->balance($workspace),
            'credit_debt' => $workspace->credit_debt,
            'usage_period' => $period === null ? null : ['starts_at' => $period->getAttribute('starts_at'), 'ends_at' => $period->getAttribute('ends_at'), 'credits_used' => $period->getAttribute('credits_used'), 'credits_limit' => $period->getAttribute('credits_limit'), 'overage_credits_used' => $period->getAttribute('overage_credits_used')],
            'billing_customers' => array_values($workspace->billingCustomers()->get()->map(fn (BillingCustomer $customer): array => ['gateway' => $customer->gateway->value, 'customer_id' => $customer->getAttribute('gateway_customer_id')])->all()),
        ];
    }
}
