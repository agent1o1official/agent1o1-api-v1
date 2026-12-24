<?php

declare(strict_types=1);

namespace App\Services\Admin\Revenue;

use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Admin\RevenueDailySnapshot;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\SubscriptionCancellation;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The revenue numbers on the super admin dashboard, built from the subscription ledger and one-time purchases; everything in UTC.
 *
 * @phpstan-import-type Row from SubscriptionLedger
 */
final readonly class RevenueMetrics
{
    public function __construct(private SubscriptionLedger $ledger) {}

    /**
     * Get the headline figures for a window of days.
     *
     * @return array<string, mixed>
     */
    public function overview(int $days): array
    {
        $now = CarbonImmutable::now();
        $since = $now->subDays($days);
        $paying = $this->ledger->payingAt($now);
        $mrr = $this->ledger->mrrAt($now);
        $movement = $this->movement($since, $now);

        return [
            'currency' => strtoupper(config()->string('payments.currency')),
            'window_days' => $days,
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'paying_subscriptions' => count($paying),
            'arpa' => $paying === [] ? 0 : intdiv($mrr, count(array_unique(array_column($paying, 'workspace_id')))),
            'trialing' => count(array_filter($this->ledger->rows(), fn (array $row): bool => $row['status'] === 'trialing' && ($row['trial_ends_at']?->isFuture() ?? false))),
            'mrr_previous' => $this->ledger->mrrAt($since),
            ...$movement,
            'one_time' => $this->oneTime($since, $now),
        ];
    }

    /**
     * Get how monthly revenue moved between two moments: new, churned and net.
     *
     * @return array{new_mrr: int, churned_mrr: int, net_new_mrr: int}
     */
    public function movement(CarbonInterface $from, CarbonInterface $to): array
    {
        $new = 0;
        $churned = 0;

        foreach ($this->ledger->rows() as $row) {
            if ($row['billable_from']->gt($from) && $row['billable_from']->lte($to) && ($row['ended_at'] === null || $row['ended_at']->gt($row['billable_from']))) {
                $new += $row['mrr'];
            }

            if ($row['ended_at'] !== null && $row['ended_at']->gt($from) && $row['ended_at']->lte($to) && $row['billable_from']->lt($row['ended_at'])) {
                $churned += $row['mrr'];
            }
        }

        return ['new_mrr' => $new, 'churned_mrr' => $churned, 'net_new_mrr' => $new - $churned];
    }

    /**
     * Get monthly revenue for each day, or one day a week or month, from the nightly snapshots where there are some and the ledger otherwise.
     *
     * @param  'day'|'week'|'month'  $every
     *
     * @return list<array{date: string, mrr: int}>
     */
    public function series(CarbonInterface $from, CarbonInterface $to, string $every = 'day'): array
    {
        $snapshots = [];

        foreach (RevenueDailySnapshot::query()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get() as $snapshot) {
            $snapshots[$snapshot->date->toDateString()] = $snapshot->mrr_cents;
        }

        $series = [];

        $start = CarbonImmutable::parse($from)->startOfDay();

        for ($step = 0; ($day = $this->stepAfter($start, $step, $every))->lte($to); $step++) {
            $date = $day->toDateString();
            $series[] = ['date' => $date, 'mrr' => array_key_exists($date, $snapshots) ? Cast::int($snapshots[$date]) : $this->ledger->mrrAt($day->endOfDay())];
        }

        return $series;
    }

    /** Get the day a number of days, weeks or months after another; counting from the first keeps month ends in place. */
    private function stepAfter(CarbonImmutable $start, int $steps, string $every): CarbonImmutable
    {
        return match ($every) {
            'week' => $start->addWeeks($steps),
            'month' => $start->addMonthsNoOverflow($steps),
            default => $start->addDays($steps),
        };
    }

    /**
     * Get monthly revenue and subscriptions per plan now.
     *
     * @return list<array{plan: string, subscriptions: int, mrr: int}>
     */
    public function plans(): array
    {
        $plans = [];

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $plans[$row['plan']] ??= ['plan' => $row['plan'], 'subscriptions' => 0, 'mrr' => 0];
            $plans[$row['plan']]['subscriptions']++;
            $plans[$row['plan']]['mrr'] += $row['mrr'];
        }

        usort($plans, fn (array $a, array $b): int => $b['mrr'] <=> $a['mrr']);

        return $plans;
    }

    /**
     * Get churn over a window: how many paying subscriptions ended, the rate, and why people said they left.
     *
     * @return array<string, mixed>
     */
    public function churn(int $days): array
    {
        $now = CarbonImmutable::now();
        $since = $now->subDays($days);
        $atStart = array_flip(array_column($this->ledger->payingAt($since), 'id'));
        $startCount = count($atStart);
        $ended = array_filter($this->ledger->rows(), fn (array $row): bool => $row['mrr'] > 0 && $row['ended_at'] !== null && $row['ended_at']->gt($since) && $row['ended_at']->lte($now) && $row['billable_from']->lt($row['ended_at']));
        $reasons = [];

        foreach (SubscriptionCancellation::query()->where('created_at', '>=', $since)->selectRaw('reason, count(*) as total')->groupBy('reason')->toBase()->get() as $row) {
            $reasons[Cast::string($row->reason ?? 'unknown') ?: 'unknown'] = Cast::int($row->total ?? 0);
        }

        return [
            'window_days' => $days,
            'churned_subscriptions' => count($ended),
            'churned_mrr' => array_sum(array_column($ended, 'mrr')),
            'rate' => $startCount === 0 ? null : round(count(array_filter($ended, fn (array $row): bool => isset($atStart[$row['id']]))) / $startCount, 4),
            'reasons' => $reasons,
        ];
    }

    /**
     * Get how trials are going: started in the window, running now and how many of those that ended became paying.
     *
     * @return array<string, mixed>
     */
    public function trials(int $days): array
    {
        $now = CarbonImmutable::now();
        $since = $now->subDays($days);
        $withTrial = array_filter($this->ledger->rows(), fn (array $row): bool => $row['trial_ends_at'] !== null && $row['trial_ends_at']->gt($row['created_at']));
        $started = array_filter($withTrial, fn (array $row): bool => $row['created_at']->gt($since));
        $finished = array_filter($withTrial, fn (array $row): bool => $row['trial_ends_at']->gt($since) && $row['trial_ends_at']->lte($now));
        $converted = array_filter($finished, fn (array $row): bool => $row['ended_at'] === null || $row['ended_at']->gt($row['trial_ends_at']));

        return [
            'window_days' => $days,
            'started' => count($started),
            'running' => count(array_filter($withTrial, fn (array $row): bool => $row['trial_ends_at']->isFuture() && $row['ended_at'] === null)),
            'finished' => count($finished),
            'converted' => count($converted),
            'conversion_rate' => $finished === [] ? null : round(count($converted) / count($finished), 4),
        ];
    }

    /**
     * Get one-time revenue between two moments: credit packs and lifetime plans.
     *
     * @return array{credit_packs: int, lifetime_plans: int, total: int}
     */
    public function oneTime(CarbonInterface $from, CarbonInterface $to): array
    {
        $packs = Cast::int(CreditPack::query()->where('status', CreditPackStatus::Active)->whereBetween('purchased_at', [$from, $to])->sum('price_cents'));
        $lifetime = Cast::int(PlanGrant::query()->where('source', PlanGrantSource::LifetimePurchase)->where('status', '!=', PlanGrantStatus::Revoked)->whereBetween('granted_at', [$from, $to])->sum('price_cents'));

        return ['credit_packs' => $packs, 'lifetime_plans' => $lifetime, 'total' => $packs + $lifetime];
    }

    /**
     * Get the workspaces paying the most each month.
     *
     * @return list<array{workspace_id: string, workspace: ?string, mrr: int, plans: list<string>}>
     */
    public function topCustomers(int $limit): array
    {
        $customers = [];

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $customers[$row['workspace_id']] ??= ['workspace_id' => $row['workspace_id'], 'workspace' => $row['workspace'], 'mrr' => 0, 'plans' => []];
            $customers[$row['workspace_id']]['mrr'] += $row['mrr'];
            $customers[$row['workspace_id']]['plans'][] = $row['plan'];
        }

        usort($customers, fn (array $a, array $b): int => $b['mrr'] <=> $a['mrr']);

        return array_slice($customers, 0, $limit);
    }

    /**
     * Get the ledger as CSV lines, header first.
     *
     * @return list<list<string>>
     */
    public function export(): array
    {
        $lines = [['subscription_id', 'workspace_id', 'workspace', 'plan', 'interval', 'status', 'mrr_cents', 'created_at', 'billable_from', 'ended_at']];

        foreach ($this->ledger->rows() as $row) {
            $lines[] = [$row['id'], $row['workspace_id'], $this->spreadsheetSafe((string) $row['workspace']), $row['plan'], (string) $row['interval'], $row['status'], (string) $row['mrr'], $row['created_at']->toIso8601String(), $row['billable_from']->toIso8601String(), $row['ended_at']?->toIso8601String() ?? ''];
        }

        return $lines;
    }

    /** Quote a customer's text that a spreadsheet would otherwise run as a formula. */
    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }

    /** Record today's figures, replacing any made earlier today. */
    public function snapshot(?CarbonInterface $day = null): RevenueDailySnapshot
    {
        $day = CarbonImmutable::parse($day ?? now());
        $start = $day->startOfDay();
        $end = $day->endOfDay();
        $movement = $this->movement($start, $end);

        return RevenueDailySnapshot::query()->updateOrCreate(['date' => $day->toDateString()], [
            'currency' => strtoupper(config()->string('payments.currency')),
            'mrr_cents' => $this->ledger->mrrAt($end),
            'paying_subscriptions' => count($this->ledger->payingAt($end)),
            'trialing_subscriptions' => count(array_filter($this->ledger->rows(), fn (array $row): bool => $row['trial_ends_at'] !== null && $row['trial_ends_at']->gt($end) && $row['created_at']->lte($end) && $row['ended_at'] === null)),
            'new_mrr_cents' => $movement['new_mrr'],
            'churned_mrr_cents' => $movement['churned_mrr'],
            'one_time_cents' => $this->oneTime($start, $end)['total'],
        ]);
    }
}
