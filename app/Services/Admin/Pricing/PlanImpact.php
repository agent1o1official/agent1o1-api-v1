<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;

/** What a proposed plan change would do to the customers already on it, writing nothing; a price change only reaches new buyers. */
final readonly class PlanImpact
{
    /**
     * Preview it.
     *
     * @param  array<string, mixed>  $proposed
     *
     * @return array<string, mixed>
     */
    public function preview(Plan $plan, array $proposed): array
    {
        $subscribers = Subscription::query()->where('plan_id', $plan->id)->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing])->count();
        $grants = PlanGrant::query()->where('plan_id', $plan->id)->where('status', PlanGrantStatus::Active)->count();
        $credits = $proposed['credits_monthly'] ?? null;

        return [
            'affected' => ['subscribers' => $subscribers, 'grants' => $grants],
            'credits_monthly' => is_int($credits) ? ['from' => $plan->getAttribute('credits_monthly'), 'to' => $credits, 'applies_from' => 'each workspace\'s next usage period'] : null,
            'prices' => isset($proposed['prices']) ? ['grandfathered' => $subscribers, 'note' => 'Existing subscribers keep paying their current price; new buyers pay the new one.'] : null,
            'limits' => isset($proposed['limits']) ? ['note' => 'Lower limits only stop new things being made; nothing already made is removed.'] : null,
        ];
    }
}
