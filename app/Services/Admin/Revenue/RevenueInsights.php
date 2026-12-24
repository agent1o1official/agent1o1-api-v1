<?php

declare(strict_types=1);

namespace App\Services\Admin\Revenue;

use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Auth\User;
use App\Models\Billing\CreditPack;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\Subscription;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * The deeper revenue and growth views: payments failing now, monthly paying cohorts, lifetime value by plan, credit revenue, activation, sign-ups by sign-in method and expansion.
 *
 * Money is in cents of the one currency the app sells in, valued as
 * `SubscriptionLedger` values it.
 */
final readonly class RevenueInsights
{
    public function __construct(private SubscriptionLedger $ledger) {}

    /**
     * List subscriptions whose payment is failing, longest first, with what is at risk.
     *
     * @return array{total_at_risk: int, subscriptions: list<array<string, mixed>>}
     */
    public function failedPayments(): array
    {
        $mrr = array_column($this->ledger->rows(), 'mrr', 'id');
        $failing = Subscription::query()->with(['plan', 'workspace' => function (BelongsTo $workspace): void {
            $workspace->withTrashed();
        }])->where('status', SubscriptionStatus::PastDue)->orderByRaw('coalesce(dunning_started_at, updated_at)')->get();
        $subscriptions = array_values($failing
            ->map(fn (Subscription $subscription): array => [
                'subscription_id' => $subscription->id,
                'workspace_id' => $subscription->workspace_id,
                'workspace' => $subscription->workspace->name,
                'plan' => $subscription->plan->slug ?? 'unknown',
                'interval' => $subscription->interval?->value,
                'gateway' => $subscription->gateway,
                'mrr_at_risk' => $mrr[$subscription->id] ?? 0,
                'failing_since' => ($since = $subscription->dunning_started_at ?? $subscription->updated_at)?->toIso8601String(),
                'days_overdue' => (int) ($since?->diffInDays(now(), true) ?? 0),
            ])->all());

        return ['total_at_risk' => array_sum(array_column($subscriptions, 'mrr_at_risk')), 'subscriptions' => $subscriptions];
    }

    /**
     * Group paying workspaces by the month they first paid, and the share still paying each month after.
     *
     * @return list<array{cohort: string, workspaces: int, retention_percent: list<?float>}>
     */
    public function cohorts(int $months): array
    {
        $now = CarbonImmutable::now();
        $firstPaid = [];

        foreach ($this->ledger->rows() as $row) {
            if ($this->ledger->hasPaidBy($row, $now)) {
                $current = $firstPaid[$row['workspace_id']] ?? null;
                $firstPaid[$row['workspace_id']] = $current === null || $row['billable_from']->lt($current) ? $row['billable_from'] : $current;
            }
        }

        $cohorts = [];

        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $start = $now->startOfMonth()->subMonths($offset);
            $members = array_keys(array_filter($firstPaid, fn (CarbonImmutable $paidAt): bool => $paidAt->between($start, $start->endOfMonth())));
            $retention = [];

            for ($month = 0; $month <= $offset; $month++) {
                $checkAt = $start->addMonths($month)->endOfMonth()->min($now);
                $paying = array_flip(array_column($this->ledger->payingAt($checkAt), 'workspace_id'));
                $retention[] = $members === [] ? null : round(count(array_filter($members, fn (string $workspace): bool => isset($paying[$workspace]))) / count($members) * 100, 1);
            }

            $cohorts[] = ['cohort' => $start->format('Y-m'), 'workspaces' => count($members), 'retention_percent' => $retention];
        }

        return $cohorts;
    }

    /**
     * Get lifetime value by plan: what customers have paid so far, and an estimate from monthly revenue over the plan's monthly churn.
     *
     * @return list<array{plan: string, customers: int, revenue_to_date: int, average_months: float, arpa: int, monthly_churn_percent: ?float, estimated_ltv: ?int}>
     */
    public function lifetimeValue(): array
    {
        $now = CarbonImmutable::now();
        $byPlan = [];

        foreach ($this->ledger->rows() as $row) {
            if (! $this->ledger->hasPaidBy($row, $now)) {
                continue;
            }

            $months = $row['billable_from']->diffInMonths($this->ledger->earnedUntil($row, $now));
            $byPlan[$row['plan']][] = ['months' => $months, 'revenue' => (int) round($row['mrr'] * $months), 'mrr' => $row['mrr'], 'ended' => $row['ended_at'] !== null && $row['ended_at']->lte($now)];
        }

        $plans = [];

        foreach ($byPlan as $plan => $rows) {
            $customers = count($rows);
            $customerMonths = array_sum(array_column($rows, 'months'));
            $ended = count(array_filter($rows, fn (array $row): bool => $row['ended']));
            $arpa = intdiv(array_sum(array_column($rows, 'mrr')), $customers);
            $churn = $customerMonths > 0 ? $ended / $customerMonths : null;

            $plans[] = [
                'plan' => (string) $plan,
                'customers' => $customers,
                'revenue_to_date' => array_sum(array_column($rows, 'revenue')),
                'average_months' => round($customerMonths / $customers, 1),
                'arpa' => $arpa,
                'monthly_churn_percent' => $churn === null ? null : round($churn * 100, 2),
                'estimated_ltv' => $churn === null || $churn <= 0.0 ? null : (int) round($arpa / $churn),
            ];
        }

        usort($plans, fn (array $a, array $b): int => $b['revenue_to_date'] <=> $a['revenue_to_date']);

        return $plans;
    }

    /**
     * Get what credits brought in over the last days: packs sold, credits spent and overage billed.
     *
     * @return array<string, mixed>
     */
    public function credits(int $days): array
    {
        $since = now()->subDays($days);
        $packs = CreditPack::query()->where('status', CreditPackStatus::Active)->where('purchased_at', '>=', $since);
        $spent = CreditTransaction::query()->where('created_at', '>=', $since);
        $overage = OverageInvoice::query()->where('created_at', '>=', $since);

        return [
            'window_days' => $days,
            'packs_sold' => (clone $packs)->count(),
            'pack_credits_sold' => (int) (clone $packs)->sum('credits_amount'),
            'pack_revenue' => (int) (clone $packs)->sum('price_cents'),
            'credits_spent' => (int) (clone $spent)->sum('credits'),
            'overage_credits' => (int) (clone $spent)->sum('overage_credits'),
            'overage_invoices' => [
                'paid' => (clone $overage)->where('status', 'paid')->count(),
                'failed' => (clone $overage)->where('status', 'failed')->count(),
                'billed_amount' => (int) (clone $overage)->where('status', 'paid')->sum('amount_cents'),
            ],
        ];
    }

    /**
     * Get the share of people who signed up in the window that finished a run within a day, a week and a month.
     *
     * @return array{signups: int, horizons: array<string, array{eligible: int, activated: int, percent: ?float}>}
     */
    public function activation(int $days): array
    {
        $now = CarbonImmutable::now();
        $users = User::query()->where('created_at', '>=', $now->subDays($days))->get(['id', 'created_at']);
        $firstRuns = Run::query()->where('status', RunStatus::Completed)->whereIn('triggered_by', $users->pluck('id'))
            ->groupBy('triggered_by')->selectRaw('triggered_by, min(coalesce(finished_at, updated_at)) as first_run')->toBase()->pluck('first_run', 'triggered_by');
        $horizons = [];

        foreach (['24h' => 1, '7d' => 7, '30d' => 30] as $label => $horizon) {
            $eligible = $users->filter(fn (User $user): bool => $user->created_at !== null && $user->created_at->addDays($horizon)->lte($now));
            $activated = $eligible->filter(function (User $user) use ($firstRuns, $horizon): bool {
                $first = $firstRuns[$user->id] ?? null;

                return $first !== null && $user->created_at !== null && CarbonImmutable::parse(Cast::string($first))->lte($user->created_at->addDays($horizon));
            });
            $horizons[$label] = ['eligible' => $eligible->count(), 'activated' => $activated->count(), 'percent' => $eligible->isEmpty() ? null : round($activated->count() / $eligible->count() * 100, 1)];
        }

        return ['signups' => $users->count(), 'horizons' => $horizons];
    }

    /**
     * Get sign-ups in the window by how people signed in, and how many of each went on to run something and to pay.
     *
     * @return list<array{method: string, signups: int, activated: int, paid: int, paid_percent: float}>
     */
    public function acquisition(int $days): array
    {
        $users = collect(Cast::strings(User::query()->where('created_at', '>=', now()->subDays($days))->pluck('id')->all()));
        $methods = DB::table('social_accounts')->whereIn('user_id', $users)->oldest()->pluck('provider', 'user_id');
        $activated = Run::query()->where('status', RunStatus::Completed)->whereIn('triggered_by', $users)->distinct()->pluck('triggered_by')->flip();
        $paid = Workspace::query()->whereIn('owner_id', $users)->whereIn('id', Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue, SubscriptionStatus::Canceled])->select('workspace_id'))->pluck('owner_id')->flip();
        $groups = $users->groupBy(fn (string $id): string => Cast::string($methods[$id] ?? 'email'));
        $rows = [];

        foreach ($groups as $method => $ids) {
            $paidCount = $ids->filter(fn (string $id): bool => $paid->has($id))->count();
            $rows[] = ['method' => (string) $method, 'signups' => $ids->count(), 'activated' => $ids->filter(fn (string $id): bool => $activated->has($id))->count(), 'paid' => $paidCount, 'paid_percent' => round($paidCount / max(1, $ids->count()) * 100, 1)];
        }

        usort($rows, fn (array $a, array $b): int => $b['signups'] <=> $a['signups']);

        return $rows;
    }

    /**
     * Compare what each workspace paid a month at the start and end of the window: expansion, contraction, new and lost revenue.
     *
     * @return array{new: int, expansion: int, contraction: int, churned: int, net: int, expanded_workspaces: list<array{workspace_id: string, from: int, to: int}>}
     */
    public function expansion(int $days): array
    {
        $before = $this->mrrByWorkspace(CarbonImmutable::now()->subDays($days));
        $after = $this->mrrByWorkspace(CarbonImmutable::now());
        $totals = ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 0];
        $expanded = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $workspace) {
            $from = $before[$workspace] ?? 0;
            $to = $after[$workspace] ?? 0;

            match (true) {
                $from === 0 && $to > 0 => $totals['new'] += $to,
                $to === 0 && $from > 0 => $totals['churned'] += $from,
                $to > $from => $totals['expansion'] += $to - $from,
                $to < $from => $totals['contraction'] += $from - $to,
                default => null,
            };

            if ($from > 0 && $to > $from) {
                $expanded[] = ['workspace_id' => (string) $workspace, 'from' => $from, 'to' => $to];
            }
        }

        return [...$totals, 'net' => $totals['new'] + $totals['expansion'] - $totals['contraction'] - $totals['churned'], 'expanded_workspaces' => $expanded];
    }

    /**
     * Get each workspace's monthly revenue at a moment.
     *
     * @return array<string, int>
     */
    private function mrrByWorkspace(CarbonImmutable $at): array
    {
        $totals = [];

        foreach ($this->ledger->payingAt($at) as $row) {
            $totals[$row['workspace_id']] = ($totals[$row['workspace_id']] ?? 0) + $row['mrr'];
        }

        return $totals;
    }
}
