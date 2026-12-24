<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditGrantAllocation;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\FreeCreditPolicy;
use App\Services\Billing\Experiments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Open each workspace's monthly usage periods and give each its allowance.
 *
 * A subscribed workspace's periods follow its billing cycle, a month at a
 * time; any other workspace's follow the calendar month.
 */
final readonly class UsagePeriods
{
    /** How far clamping to shorter months can move a monthly boundary from the cycle's own end. */
    private const int MONTH_END_DRIFT_DAYS = 3;

    public function __construct(
        private CreditWallet $wallet,
        private FreeCreditPolicy $freeCredits,
        private Experiments $experiments,
    ) {}

    /** Get the period covering now, opening one if none does. */
    public function current(Workspace $workspace): UsagePeriod
    {
        return $this->covering($workspace) ?? $this->open($workspace);
    }

    /**
     * Bring the current period in line with a subscription change.
     *
     * A new billing cycle closes the period and opens the next; a plan change resizes the allowance, keeping what was spent.
     */
    public function sync(Workspace $workspace): UsagePeriod
    {
        return DB::transaction(function () use ($workspace): UsagePeriod {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            $current = $this->covering($workspace, lock: true);
            $subscription = $workspace->activeSubscription();
            $now = CarbonImmutable::now();
            [$windowStart, $windowEnd] = $this->window($subscription, $now);
            $carried = null;

            if ($current instanceof UsagePeriod && $subscription?->current_period_starts_at !== null && $windowStart->gt($current->starts_at)) {
                $carried = $this->restartedEarly($current, $subscription, $windowStart) ? $this->allowanceUsed($current) : null;
                $this->close($current, $windowStart);
                $current = null;
            }

            if (! $current instanceof UsagePeriod) {
                return $this->open($workspace, $carried);
            }

            // A period opened before the gateway reported the new cycle ends with the calendar month, which would grant a second allowance inside one paid cycle.
            if ($this->isInCycle($subscription, $now) && ! $current->ends_at->equalTo($windowEnd)) {
                $this->stretch($current, $windowEnd);
            }

            [$plan, $source, $credits] = $this->allowance($workspace);

            $current->update(['plan_id' => $plan?->id, 'subscription_id' => $subscription?->id, 'credits_limit' => $credits]);
            $this->resizeAllowance($current, $source, $credits);

            return $current;
        });
    }

    /** Find the period covering now. */
    private function covering(Workspace $workspace, bool $lock = false): ?UsagePeriod
    {
        return UsagePeriod::query()
            ->where('workspace_id', $workspace->id)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->latest('starts_at')
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->first();
    }

    /** Open the period covering now with the workspace locked, so it is never seen without its allowance. */
    private function open(Workspace $workspace, ?int $carried = null): UsagePeriod
    {
        return DB::transaction(function () use ($workspace, $carried): UsagePeriod {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->value('id');

            return $this->covering($workspace, lock: true) ?? $this->create($workspace, $carried);
        });
    }

    /**
     * Create the period covering now, with its allowance as a grant that lapses with it.
     *
     * A cycle restarted early passes what its allowance had used, and rolls nothing over: the new allowance still holds the rest.
     */
    private function create(Workspace $workspace, ?int $carried): UsagePeriod
    {
        $subscription = $workspace->activeSubscription();
        [$plan, $source, $credits] = $this->allowance($workspace);
        [$startsAt, $endsAt] = $this->window($subscription, CarbonImmutable::now());

        $previous = UsagePeriod::query()->where('workspace_id', $workspace->id)->latest('ends_at')->first();

        if ($previous instanceof UsagePeriod && $previous->ends_at->gt($startsAt)) {
            $startsAt = $previous->ends_at;
        }

        if ($startsAt->gte($endsAt)) {
            $endsAt = $startsAt->addMonthNoOverflow();
        }

        $period = UsagePeriod::query()->firstOrCreate(
            ['workspace_id' => $workspace->id, 'starts_at' => $startsAt],
            ['ends_at' => $endsAt, 'plan_id' => $plan?->id, 'subscription_id' => $subscription?->id, 'credits_limit' => $credits, 'carried_allowance_used' => $carried ?? 0],
        );

        if ($period->wasRecentlyCreated) {
            $this->resizeAllowance($period, $source, $credits);

            if ($carried === null && $previous instanceof UsagePeriod && $plan instanceof Plan && $source === CreditGrantSource::Plan) {
                $this->rollOver($previous, $period, $plan);
            }
        }

        return $period;
    }

    /**
     * Decide the allowance: trial credits while trialing, free credits on a free plan when the abuse checks allow, else the plan's monthly credits.
     *
     * @return array{?Plan, CreditGrantSource, ?int}
     */
    private function allowance(Workspace $workspace): array
    {
        $plan = $workspace->currentPlan();

        $source = match (true) {
            $workspace->activeSubscription()?->status === SubscriptionStatus::Trialing => CreditGrantSource::Trial,
            $plan instanceof Plan && $plan->price_monthly === 0 => CreditGrantSource::Free,
            default => CreditGrantSource::Plan,
        };

        $credits = match ($source) {
            CreditGrantSource::Trial => $plan instanceof Plan ? $this->trialCredits($workspace, $plan) : null,
            CreditGrantSource::Free => $this->freeCredits->reasonDenied($workspace) === null ? $plan->credits_monthly : 0,
            default => $this->paidCredits($workspace, $plan),
        };

        return [$plan, $source, $credits];
    }

    /** Get the plan's monthly credits, or the previous plan's while an upgrade to it has not been charged yet. */
    private function paidCredits(Workspace $workspace, ?Plan $plan): ?int
    {
        if (! $plan instanceof Plan) {
            return null;
        }

        $subscription = $workspace->activeSubscription();
        $held = $subscription?->credits_plan_id !== null && $subscription->getAttribute('plan_id') === $plan->id
            ? Plan::query()->find($subscription->credits_plan_id)
            : null;

        return $held instanceof Plan ? min($held->credits_monthly, $plan->credits_monthly) : $plan->credits_monthly;
    }

    /** Get a trial's credits: the plan's, unless a running trial-credits experiment gives this workspace another amount. */
    private function trialCredits(Workspace $workspace, Plan $plan): int
    {
        $credits = $this->experiments->setting('trial-credits', $workspace->id, 'credits', $plan->trialCredits());

        return is_numeric($credits) ? max(0, (int) $credits) : $plan->trialCredits();
    }

    /** Make the period's allowance grant match its limit, counting what the old grant already spent. */
    private function resizeAllowance(UsagePeriod $period, CreditGrantSource $source, ?int $credits): void
    {
        $current = $this->allowanceGrants($period)->latest()->first();

        if ($current !== null && $current->amount === $credits && $current->source === $source) {
            return;
        }

        $spent = $this->allowanceUsed($period);
        $version = $this->allowanceHistory($period)->count() + 1;

        if ($current !== null) {
            $this->wallet->revoke($current, "Allowance changed to {$credits}");
        }

        if ($credits === null || $credits === 0) {
            return;
        }

        $this->wallet->grant($period->workspace, $source, $credits, [
            'idempotency_key' => "allowance:{$period->id}:v{$version}",
            'usage_period_id' => $period->id,
            'starts_at' => $period->starts_at,
            'expires_at' => $period->ends_at,
            'remaining' => max(0, $credits - $spent),
            'settle_debt' => $current === null,
            'reason' => $current === null ? 'Allowance for the period' : 'Allowance changed with the plan',
        ]);
    }

    /** Get how much of its allowance the period has used; a smaller or empty allowance in between must not forget it. */
    private function allowanceUsed(UsagePeriod $period): int
    {
        $current = $this->allowanceGrants($period)->latest()->first();
        $recorded = $period->carried_allowance_used
            + (int) CreditGrantAllocation::query()->whereIn('credit_grant_id', $this->allowanceHistory($period)->select('id'))->sum('credits')
            + (int) $this->allowanceHistory($period)->sum('debt_settled');

        return max($recorded, $current === null ? 0 : $current->amount - $current->remaining);
    }

    /** Determine whether the same paid subscription started a new cycle before the old one was over, as a switch of billing interval can. */
    private function restartedEarly(UsagePeriod $period, Subscription $subscription, CarbonImmutable $restartsAt): bool
    {
        return $subscription->status === SubscriptionStatus::Active
            && $period->getAttribute('subscription_id') === $subscription->id
            && $period->ends_at->gt($restartsAt->addDay())
            && $this->allowanceHistory($period)->latest()->first()?->source === CreditGrantSource::Plan;
    }

    /** Move a period's end, and its allowance's expiry, to where the billing cycle says it ends. */
    private function stretch(UsagePeriod $period, CarbonImmutable $endsAt): void
    {
        $period->update(['ends_at' => $endsAt]);

        CreditGrant::query()->where('usage_period_id', $period->id)->whereNull('revoked_at')->whereNull('expired_at')->update(['expires_at' => $endsAt]);
    }

    /** End a period early, when a new billing cycle starts, and retire what is left of its allowance. */
    private function close(UsagePeriod $period, CarbonImmutable $endsAt): void
    {
        $period->update(['ends_at' => $endsAt]);

        $this->allowanceGrants($period)->get()->each(fn (CreditGrant $grant): bool => $grant->update(['lapsed' => $this->wallet->revoke($grant, 'Billing cycle ended')]));
    }

    /** Carry the share the plan allows of what the last period left unused into the new one; it lapses with it, so it never piles up. */
    private function rollOver(UsagePeriod $previous, UsagePeriod $period, Plan $plan): void
    {
        $percent = $plan->creditRolloverPercent();
        $allowance = $percent === 0 ? null : CreditGrant::query()->where('usage_period_id', $previous->id)->where('source', CreditGrantSource::Plan)->latest()->latest('id')->first();

        if (! $allowance instanceof CreditGrant) {
            return;
        }

        $credits = intdiv(($allowance->lapsed ?? $allowance->remaining) * $percent, 100);

        if ($credits === 0) {
            return;
        }

        $this->wallet->grant($period->workspace, CreditGrantSource::Rollover, $credits, [
            'idempotency_key' => "rollover:{$previous->id}",
            'usage_period_id' => $period->id,
            'expires_at' => $period->ends_at,
            'reason' => "{$percent}% of last period's unused credits",
        ]);
    }

    /**
     * Query the period's allowance grants that are still in effect.
     *
     * @return Builder<CreditGrant>
     */
    private function allowanceGrants(UsagePeriod $period): Builder
    {
        return $this->allowanceHistory($period)->whereNull('revoked_at');
    }

    /**
     * Query every allowance grant the period ever had, revoked ones included.
     *
     * @return Builder<CreditGrant>
     */
    private function allowanceHistory(UsagePeriod $period): Builder
    {
        return CreditGrant::query()
            ->where('usage_period_id', $period->id)
            ->whereIn('source', [CreditGrantSource::Plan, CreditGrantSource::Free, CreditGrantSource::Trial]);
    }

    /**
     * Get the month-long window a period opened now covers.
     *
     * Months are counted from the cycle's start, and the last one runs to the cycle's end, so a cycle
     * anchored late in a month never splits off a few days with an allowance of their own.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function window(?Subscription $subscription, CarbonImmutable $now): array
    {
        $cycleStart = $subscription?->current_period_starts_at;
        $cycleEnd = $subscription?->current_period_ends_at;

        if ($cycleStart === null || $cycleEnd === null || ! $this->isInCycle($subscription, $now)) {
            $start = $now->startOfMonth();

            return [$start, $start->addMonthNoOverflow()];
        }

        $months = 0;
        $next = $cycleStart->addMonthNoOverflow();

        while ($next->lte($now) && $next->addDays(self::MONTH_END_DRIFT_DAYS)->lt($cycleEnd)) {
            $months++;
            $next = $cycleStart->addMonthsNoOverflow($months + 1);
        }

        return [
            $cycleStart->addMonthsNoOverflow($months),
            $next->addDays(self::MONTH_END_DRIFT_DAYS)->lt($cycleEnd) ? $next : $cycleEnd,
        ];
    }

    /** Determine whether now falls within the subscription's reported billing cycle. */
    private function isInCycle(?Subscription $subscription, CarbonImmutable $now): bool
    {
        $cycleStart = $subscription?->current_period_starts_at;
        $cycleEnd = $subscription?->current_period_ends_at;

        return $cycleStart !== null && $cycleEnd !== null && $now->gte($cycleStart) && $now->lt($cycleEnd);
    }
}
