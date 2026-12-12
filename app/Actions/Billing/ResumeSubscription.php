<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/** Undo a cancellation while the paid period is still running. */
final readonly class ResumeSubscription
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Keep the subscription going; not every gateway can.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace): Subscription
    {
        $subscription = $workspace->liveSubscription();

        if (! $subscription instanceof Subscription || ! $subscription->onGracePeriod()) {
            throw new BillingRequestRejected('This workspace has no cancelled subscription to resume.');
        }

        return $this->payments->driver($subscription->gateway)->resume($subscription);
    }
}
