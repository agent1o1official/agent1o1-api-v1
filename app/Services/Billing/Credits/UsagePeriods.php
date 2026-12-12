<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/**
 * Open each workspace's monthly usage periods and give each its allowance.
 *
 * A subscribed workspace's periods follow its billing cycle, a month at a
 * time; any other workspace's follow the calendar month.
 */
final readonly class UsagePeriods
{
    public function __construct(
        private CreditWallet $wallet,
    ) {}

    /** Get the period covering now, opening one if none does. */
    public function current(Workspace $workspace): UsagePeriod
    {
        $now = now();

        return UsagePeriod::query()
            ->where('workspace_id', $workspace->id)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->latest('starts_at')
            ->first() ?? $this->open($workspace);
    }

    /** Open the period covering now, with the plan's allowance as a grant that lapses with it. */
    private function open(Workspace $workspace): UsagePeriod
    {
        $plan = $workspace->currentPlan();
        $subscription = $workspace->activeSubscription();
        [$startsAt, $endsAt] = $this->window($subscription, CarbonImmutable::now());

        $previousEnd = UsagePeriod::query()->where('workspace_id', $workspace->id)->max('ends_at');

        if (is_string($previousEnd) && CarbonImmutable::parse($previousEnd)->gt($startsAt)) {
            $startsAt = CarbonImmutable::parse($previousEnd);
        }

        $source = match (true) {
            $subscription?->status === SubscriptionStatus::Trialing => CreditGrantSource::Trial,
            $plan instanceof Plan && $plan->price_monthly === 0 => CreditGrantSource::Free,
            default => CreditGrantSource::Plan,
        };

        $credits = $source === CreditGrantSource::Trial ? $plan?->trialCredits() : $plan?->credits_monthly;

        $period = UsagePeriod::query()->firstOrCreate(
            ['workspace_id' => $workspace->id, 'starts_at' => $startsAt],
            ['ends_at' => $endsAt, 'plan_id' => $plan?->id, 'subscription_id' => $subscription?->id, 'credits_limit' => $credits],
        );

        if ($period->wasRecentlyCreated && $credits !== null && $credits > 0) {
            $this->wallet->grant($workspace, $source, $credits, [
                'idempotency_key' => "allowance:{$period->id}",
                'usage_period_id' => $period->id,
                'starts_at' => $startsAt,
                'expires_at' => $endsAt,
                'reason' => 'Allowance for the period',
            ]);
        }

        return $period;
    }

    /**
     * Get the month-long window a period opened now covers.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function window(?Subscription $subscription, CarbonImmutable $now): array
    {
        $cycleStart = $subscription?->current_period_starts_at;
        $cycleEnd = $subscription?->current_period_ends_at;

        if ($cycleStart === null || $cycleEnd === null || $now->lt($cycleStart) || $now->gte($cycleEnd)) {
            $start = $now->startOfMonth();

            return [$start, $start->addMonthNoOverflow()];
        }

        $start = $cycleStart->addMonthsNoOverflow((int) $cycleStart->diffInMonths($now));

        if ($start->gt($now)) {
            $start = $start->subMonthNoOverflow();
        }

        $end = $start->addMonthNoOverflow();

        return [$start, $end->gt($cycleEnd) ? $cycleEnd : $end];
    }
}
