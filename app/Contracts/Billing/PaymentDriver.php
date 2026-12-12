<?php

declare(strict_types=1);

namespace App\Contracts\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\OneTimeCheckout;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;

/** A payment gateway: Stripe or Razorpay. */
interface PaymentDriver
{
    /** Get which gateway this is. */
    public function gateway(): PaymentGateway;

    /** Determine whether its keys are present on this server. */
    public function isConfigured(): bool;

    /** Get what it can do beyond taking a payment. */
    public function capabilities(): GatewayCapabilities;

    /** Start a subscription checkout. */
    public function checkoutSubscription(SubscriptionCheckout $checkout): CheckoutSession;

    /** Start a checkout for one payment. */
    public function checkoutOneTime(OneTimeCheckout $checkout): CheckoutSession;

    /** Schedule the subscription to end with its paid period. */
    public function cancel(Subscription $subscription): Subscription;

    /** Undo a scheduled cancellation while the paid period runs. */
    public function resume(Subscription $subscription): Subscription;

    /** Re-read the subscription from the gateway and mirror it locally. */
    public function syncSubscription(Subscription $subscription): Subscription;

    /** Get a one-time link to the gateway's self-service billing page. */
    public function billingPortalUrl(Workspace $workspace, string $returnUrl): string;
}
