<?php

declare(strict_types=1);

namespace App\Services\Admin\Revenue;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Subscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Every subscription as one flat row with its monthly recurring revenue, which all revenue numbers are built from.
 *
 * Money is in cents of the one currency the app sells in. A plan is valued at
 * today's price, so the nightly snapshot is what keeps true history. A
 * subscription pays from the end of its trial until it ends; statuses that
 * never collected money are left out.
 *
 * @phpstan-type Row array{id: string, workspace_id: string, workspace: ?string, plan_id: ?string, plan: string, interval: ?string, mrr: int, status: string, created_at: CarbonImmutable, billable_from: CarbonImmutable, ended_at: ?CarbonImmutable, trial_ends_at: ?CarbonImmutable}
 */
final class SubscriptionLedger
{
    private const array COUNTED = [SubscriptionStatus::Active, SubscriptionStatus::PastDue, SubscriptionStatus::Trialing, SubscriptionStatus::Canceled];

    /** @var ?list<Row> */
    private ?array $rows = null;

    /**
     * Get every counted subscription.
     *
     * @return list<Row>
     */
    public function rows(): array
    {
        return $this->rows ??= array_values(Subscription::query()->with(['plan', 'workspace'])->whereIn('status', self::COUNTED)->get()->map(function (Subscription $subscription): array {
            $interval = $subscription->interval;
            $created = $subscription->created_at?->toImmutable() ?? CarbonImmutable::now();
            $trialEnds = $subscription->trial_ends_at?->toImmutable();
            $price = $subscription->plan !== null && $interval !== null ? $subscription->plan->priceFor($interval) : 0;

            return [
                'id' => $subscription->id,
                'workspace_id' => $subscription->workspace_id,
                'workspace' => $subscription->workspace->name,
                'plan_id' => $subscription->plan_id,
                'plan' => $subscription->plan->slug ?? 'unknown',
                'interval' => $interval?->value,
                'mrr' => $this->monthly($price, $interval),
                'status' => $subscription->status->value,
                'created_at' => $created,
                'billable_from' => $trialEnds !== null && $trialEnds->gt($created) ? $trialEnds : $created,
                'ended_at' => $subscription->ends_at?->toImmutable(),
                'trial_ends_at' => $trialEnds,
            ];
        })->all());
    }

    /**
     * Get the subscriptions paying at a moment.
     *
     * @return list<Row>
     */
    public function payingAt(CarbonInterface $at): array
    {
        return array_values(array_filter($this->rows(), fn (array $row): bool => $row['mrr'] > 0 && $row['billable_from']->lte($at) && ($row['ended_at'] === null || $row['ended_at']->gt($at))));
    }

    /**
     * Get the end of what a subscription has earned by a moment: its end or the moment itself, whichever is earlier.
     *
     * @param  Row  $row
     */
    public function earnedUntil(array $row, CarbonInterface $now): CarbonImmutable
    {
        $now = CarbonImmutable::instance($now);

        return $row['ended_at'] !== null && $row['ended_at']->lt($now) ? $row['ended_at'] : $now;
    }

    /**
     * Determine if a subscription has paid for any time by a moment: its billable interval is not empty or reversed.
     *
     * @param  Row  $row
     */
    public function hasPaidBy(array $row, CarbonInterface $now): bool
    {
        return $row['mrr'] > 0 && $row['billable_from']->lt($this->earnedUntil($row, $now));
    }

    /** Get the monthly recurring revenue at a moment. */
    public function mrrAt(CarbonInterface $at): int
    {
        return array_sum(array_column($this->payingAt($at), 'mrr'));
    }

    /** Get what one price is worth a month. */
    private function monthly(int $price, ?BillingInterval $interval): int
    {
        $months = $interval?->months();

        return $months === null ? 0 : intdiv($price, $months);
    }
}
