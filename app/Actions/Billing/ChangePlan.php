<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;

/**
 * Move a live subscription onto another plan or interval, prorated by the gateway.
 *
 * A change stays on the gateway that bills the workspace: moving gateways would leave two live mandates.
 */
final readonly class ChangePlan
{
    public function __construct(
        private PaymentManager $payments,
        private UsagePeriods $usagePeriods,
    ) {}

    /**
     * Swap the plan and resize the workspace's allowance to it.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Subscription $subscription, Plan $plan, BillingInterval $interval, ?PaymentGateway $requested = null): Subscription
    {
        if ($requested instanceof PaymentGateway && $requested !== $subscription->gateway) {
            throw new BillingRequestRejected("This workspace's subscription is billed through {$subscription->gateway->label()}. Change plans there, or cancel it before switching payment method.");
        }

        if (! $this->payments->acceptsPayments($subscription->gateway)) {
            throw new BillingRequestRejected("{$subscription->gateway->label()} payments are not available right now.");
        }

        // Where a cancellation can't be undone, the subscription still ends at the gateway whatever plan it is moved to.
        if ($subscription->onGracePeriod() && ! $this->payments->driver($subscription->gateway)->capabilities()->resume) {
            throw new BillingRequestRejected("This subscription is cancelled and {$subscription->gateway->label()} can't undo that. Subscribe again once it has ended.", 409);
        }

        if ($plan->id !== $subscription->plan_id && ! $plan->is_public) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not on sale.");
        }

        if (! $interval->isRecurring() || ! $plan->isSoldOn($interval, $subscription->gateway)) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not sold {$interval->value} through {$subscription->gateway->label()}.");
        }

        $subscription = $this->payments->driver($subscription->gateway)->swap($subscription, $plan, $interval);

        $this->usagePeriods->sync(Workspace::query()->findOrFail($subscription->workspace_id));

        return $subscription;
    }
}
