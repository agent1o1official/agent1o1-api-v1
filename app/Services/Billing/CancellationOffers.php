<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Data\Billing\CancellationOfferData;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\CancellationOffer;
use App\Enums\Billing\CancellationOutcome;
use App\Enums\Billing\CancellationReason;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\SubscriptionCancellation;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/**
 * Decide what to offer someone about to cancel, by the reason they give.
 *
 * Too expensive: a discount on a monthly plan, once per cooldown, else a cheaper plan.
 * Not using it enough: a cheaper plan. Too hard: help. Only a paid, active subscription gets an offer.
 */
final readonly class CancellationOffers
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /** Get the offer for a reason, or null when there is none. */
    public function offerFor(Workspace $workspace, ?CancellationReason $reason): ?CancellationOfferData
    {
        $subscription = $workspace->liveSubscription();

        if (! $reason instanceof CancellationReason || ! $subscription instanceof Subscription || ! $subscription->isEntitling() || $subscription->onTrial() || $subscription->onGracePeriod()) {
            return null;
        }

        return match ($reason) {
            CancellationReason::TooExpensive => $this->discount($workspace, $subscription) ?? $this->downgrade($subscription),
            CancellationReason::NotUsingEnough => $this->downgrade($subscription),
            CancellationReason::TooHard => new CancellationOfferData(CancellationOffer::Help),
            default => null,
        };
    }

    /** Offer a discount, when it is configured, the plan is monthly, the gateway can, and none was taken recently. */
    private function discount(Workspace $workspace, Subscription $subscription): ?CancellationOfferData
    {
        $percent = config()->integer('billing.cancellation.discount_percent');
        $months = config()->integer('billing.cancellation.discount_months');

        if ($percent < 1 || $percent > 100 || $months < 1 || $subscription->interval !== BillingInterval::Monthly) {
            return null;
        }

        if (! $this->payments->driver($subscription->gateway)->capabilities()->retentionDiscount) {
            return null;
        }

        $alreadyGiven = SubscriptionCancellation::query()
            ->where('workspace_id', $workspace->id)
            ->where('outcome', CancellationOutcome::DiscountAccepted)
            ->where('created_at', '>=', now()->subMonths(config()->integer('billing.cancellation.offer_cooldown_months')))
            ->exists();

        return $alreadyGiven ? null : new CancellationOfferData(CancellationOffer::Discount, $percent, $months);
    }

    /** Offer a cheaper plan on the same interval, when one is on sale. */
    private function downgrade(Subscription $subscription): ?CancellationOfferData
    {
        $interval = $subscription->interval;
        $plan = $subscription->plan;

        if ($interval === null || $plan === null) {
            return null;
        }

        $cheaper = Plan::query()->where('is_active', true)->where('is_public', true)->whereNull('archived_at')->whereKeyNot($plan->id)->get()
            ->contains(fn (Plan $candidate): bool => $candidate->isSoldOn($interval, $subscription->gateway)
                && $candidate->priceFor($interval) < $plan->priceFor($interval));

        return $cheaper ? new CancellationOfferData(CancellationOffer::Downgrade) : null;
    }
}
