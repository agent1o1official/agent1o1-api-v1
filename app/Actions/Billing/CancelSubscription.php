<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/** Cancel a workspace's subscription at the end of what it paid for. */
final readonly class CancelSubscription
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Schedule the end at the gateway.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace): Subscription
    {
        $subscription = $workspace->liveSubscription() ?? throw new BillingRequestRejected('This workspace has no subscription to cancel.', 404);

        return $this->payments->driver($subscription->gateway)->cancel($subscription);
    }
}
