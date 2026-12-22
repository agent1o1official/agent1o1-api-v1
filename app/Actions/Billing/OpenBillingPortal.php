<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/** Open the gateway's self-service page for cards and invoices. */
final readonly class OpenBillingPortal
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Get the portal link for the gateway that bills the workspace, or Stripe when none does yet.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace): string
    {
        $subscription = $workspace->liveSubscription();

        // An abandoned checkout is not billing the workspace yet.
        $gateway = ! $subscription instanceof Subscription || $subscription->status === SubscriptionStatus::Incomplete ? PaymentGateway::Stripe : $subscription->gateway;

        return $this->payments->driver($gateway)->billingPortalUrl(
            $workspace,
            config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing",
        );
    }
}
