<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/**
 * Start paying for a plan.
 *
 * The plan's trial is given only to a workspace that has never subscribed.
 */
final readonly class CheckoutSubscription
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Open a checkout on the gateway asked for, or the default one.
     *
     * @throws BillingRequestRejected
     * @throws PaymentsUnavailable
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, Plan $plan, BillingInterval $interval, ?User $buyer = null, ?PaymentGateway $gateway = null): CheckoutSession
    {
        if (! $interval->isRecurring()) {
            throw new BillingRequestRejected("Interval [{$interval->value}] is not a recurring subscription.");
        }

        $live = $workspace->liveSubscription();

        if ($live instanceof Subscription && $live->status !== SubscriptionStatus::Incomplete) {
            throw new BillingRequestRejected('This workspace already has a subscription. Cancel it before choosing another plan.', 409);
        }

        $gateway = $this->payments->forPurchase($gateway);

        if (! $plan->isSoldOn($interval, $gateway)) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not sold {$interval->value} through {$gateway->label()}.");
        }

        $billingUrl = config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing";

        return $this->payments->driver($gateway)->checkoutSubscription(new SubscriptionCheckout(
            workspace: $workspace,
            plan: $plan,
            interval: $interval,
            buyer: $buyer,
            trialDays: $workspace->subscriptions()->where('status', '!=', SubscriptionStatus::Incomplete)->exists() ? 0 : $plan->trial_days,
            successUrl: $billingUrl.'?checkout=success',
            cancelUrl: $billingUrl.'?checkout=cancel',
        ));
    }
}
