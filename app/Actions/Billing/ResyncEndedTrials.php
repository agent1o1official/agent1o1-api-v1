<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;
use Throwable;

/**
 * Re-read from their gateway the subscriptions whose trial ended while they still read trialing.
 *
 * The gateway charges at the trial's end and reports it by webhook. This is the
 * backstop for a missed webhook, so a workspace can't stay on a trial plan for good.
 */
final readonly class ResyncEndedTrials
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PaymentManager $payments, private UsagePeriods $usagePeriods) {}

    /**
     * Handle the stale trials and get how many were re-synced and how many failed.
     *
     * @return array{synced: int, failed: int}
     */
    public function handle(): array
    {
        $synced = 0;
        $failed = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::Trialing)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<', now())
            ->eachById(function (Subscription $subscription) use (&$synced, &$failed): void {
                try {
                    $this->payments->driver($subscription->gateway)->syncSubscription($subscription);
                    $this->usagePeriods->sync(Workspace::query()->findOrFail($subscription->workspace_id));
                    $synced++;
                } catch (Throwable $exception) {
                    // One gateway that can't be reached must not stop the rest; the next run tries again.
                    report($exception);
                    $failed++;
                }
            });

        return ['synced' => $synced, 'failed' => $failed];
    }
}
