<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Subscription;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;
use Throwable;

/**
 * Re-read from their gateway the subscriptions whose trial has ended but which still say they are trialing.
 *
 * The gateway owns the move from trial to paid and reports it by webhook; this catches a webhook that never arrived.
 */
final readonly class SyncEndedTrials
{
    public function __construct(
        private PaymentManager $payments,
        private UsagePeriods $usagePeriods,
    ) {}

    /** Sync every stale trial and get how many were re-read. */
    public function handle(): int
    {
        $synced = 0;

        Subscription::query()
            ->with('workspace')
            ->where('status', SubscriptionStatus::Trialing)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<', now())
            ->eachById(function (Subscription $subscription) use (&$synced): void {
                try {
                    $this->payments->driver($subscription->gateway)->syncSubscription($subscription);
                } catch (Throwable $exception) {
                    report($exception);

                    return;
                }

                $this->usagePeriods->sync($subscription->workspace);
                $synced++;
            });

        return $synced;
    }
}
