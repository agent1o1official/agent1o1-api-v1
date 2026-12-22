<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Data\Billing\PaymentAttemptFailed;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PaymentFailed;

/**
 * Keep track of a subscription the gateway is still trying to charge, and tell owners and admins each time it fails.
 *
 * There is no grace period: a past-due subscription stops entitling at once. This only explains it.
 */
final readonly class RecordPaymentFailure
{
    /**
     * Create a new action instance.
     */
    public function __construct(private SendNotification $sendNotification) {}

    /** Record the failed attempt on its subscription and tell the workspace. */
    public function handle(PaymentAttemptFailed $failure): void
    {
        $subscription = $this->subscription($failure);

        if (! $subscription instanceof Subscription) {
            $this->notifyWithoutSubscription($failure);

            return;
        }

        // A late report for a subscription that has ended has nothing left to pause or retry.
        if (in_array($subscription->status, [SubscriptionStatus::Canceled, SubscriptionStatus::IncompleteExpired], true)) {
            return;
        }

        $subscription->forceFill([
            'dunning_started_at' => $subscription->dunning_started_at ?? now(),
            'dunning_attempts' => max($failure->attempts, $subscription->dunning_attempts + 1),
            'dunning_invoice_id' => $failure->invoiceId,
            'dunning_next_attempt_at' => $failure->nextAttemptAt,
        ])->save();

        $this->sendNotification->handle($subscription->workspace->ownersAndAdmins(), new PaymentFailed($subscription->workspace, $subscription->dunning_attempts, $subscription->id, $failure->invoiceId, $failure->nextAttemptAt));
    }

    /** Tell the workspace behind the customer about a failed charge that belongs to no subscription, so there is no dunning cycle to record. */
    private function notifyWithoutSubscription(PaymentAttemptFailed $failure): void
    {
        $workspace = $failure->customerId === null ? null : BillingCustomer::query()->where('gateway', $failure->gateway)->where('gateway_customer_id', $failure->customerId)->first()?->workspace;

        if ($workspace instanceof Workspace) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PaymentFailed($workspace, $failure->attempts, null, $failure->invoiceId, $failure->nextAttemptAt));
        }
    }

    /** Find the subscription the invoice was for; an invoice that names none, such as one for overage, belongs to none. */
    private function subscription(PaymentAttemptFailed $failure): ?Subscription
    {
        return $failure->subscriptionId === null ? null : Subscription::query()->where('gateway', $failure->gateway)->where('gateway_id', $failure->subscriptionId)->first();
    }
}
