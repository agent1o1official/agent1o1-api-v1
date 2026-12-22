<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\InvoiceData;
use App\Enums\Billing\BillingInterval;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/** Show what a plan change would cost before making it. */
final readonly class PreviewPlanChange
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Get the gateway's own prorated invoice, or null with no live subscription or a gateway that can't preview.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, Plan $plan, BillingInterval $interval): ?InvoiceData
    {
        $subscription = $workspace->liveSubscription();

        if (! $subscription instanceof Subscription) {
            return null;
        }

        if ($plan->id !== $subscription->plan_id && ! $plan->is_public) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not on sale.");
        }

        if (! $interval->isRecurring() || ! $plan->isSoldOn($interval, $subscription->gateway)) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not sold {$interval->value} through {$subscription->gateway->label()}.");
        }

        return $this->payments->driver($subscription->gateway)->previewSwap($subscription, $plan, $interval);
    }
}
