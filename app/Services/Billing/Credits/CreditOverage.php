<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Enums\Billing\Feature;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;

/**
 * Decide how far past zero credits a workspace may keep running, billed later.
 *
 * Only plans with credit overage offer it, the workspace turns it on, and
 * its own limit can never exceed billing.overage.default_limit.
 */
final readonly class CreditOverage
{
    /** Determine whether the workspace's plan offers overage. */
    public function isOfferedTo(Workspace $workspace): bool
    {
        return $workspace->currentPlan()?->hasFeature(Feature::CreditOverage) ?? false;
    }

    /** Determine whether the workspace can use overage: its plan offers it, and a paid subscription can be charged for it later. */
    public function isAvailableTo(Workspace $workspace): bool
    {
        if (! $this->isOfferedTo($workspace)) {
            return false;
        }

        $subscription = $workspace->activeSubscription();

        // Razorpay can only add to a later cycle, which a cancelled subscription does not have.
        return $subscription?->status === SubscriptionStatus::Active
            && ($subscription->gateway !== PaymentGateway::Razorpay || ! $subscription->onGracePeriod());
    }

    /** Determine whether the workspace has overage on, and its plan still offers it. */
    public function isEnabledFor(Workspace $workspace): bool
    {
        return $workspace->credit_overage_enabled && $this->isAvailableTo($workspace);
    }

    /** Get the highest limit any workspace may set, or null for none. */
    public function maximumLimit(): ?int
    {
        $limit = config('billing.overage.default_limit');

        return is_numeric($limit) ? max(0, (int) $limit) : null;
    }

    /** Get the workspace's limit, held under the maximum, or null for unlimited. */
    public function effectiveLimitFor(Workspace $workspace): ?int
    {
        $ceiling = $this->maximumLimit();
        $chosen = $workspace->credit_overage_limit;

        return match (true) {
            $chosen === null => $ceiling,
            $ceiling === null => max(0, $chosen),
            default => max(0, min($chosen, $ceiling)),
        };
    }

    /** Get the overage credits left this period: 0 when off, null when unlimited. */
    public function remainingFor(Workspace $workspace, UsagePeriod $period): ?int
    {
        if (! $this->isEnabledFor($workspace)) {
            return 0;
        }

        $limit = $this->effectiveLimitFor($workspace);

        return $limit === null ? null : max(0, $limit - $period->overage_credits_used);
    }

    /** Get the price of overage credits, in cents, rounded up. */
    public function priceInCents(int $credits): int
    {
        // Rounding first stops float noise, such as 7.000000000000001, from adding a cent.
        return (int) ceil(round($credits * config()->float('billing.overage.credit_value_usd') * 100, 6));
    }
}
