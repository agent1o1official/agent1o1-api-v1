<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Admin\ForecastKind;
use App\Models\Admin\Forecast;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Revenue\RevenueMetrics;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Straight-line forecasts from the last weeks: where monthly revenue and AI spend are heading, which workspaces will run out of credits soon, and how past forecasts turned out. */
final readonly class Forecasts
{
    public function __construct(private RevenueMetrics $revenue, private CreditWallet $wallet) {}

    /**
     * Project monthly recurring revenue.
     *
     * @return array{history_days: int, current: int, projected: list<array{date: string, value: int}>}
     */
    public function mrr(int $ahead): array
    {
        $history = array_column($this->revenue->series(now()->subDays(29), now()), 'mrr');

        return ['history_days' => count($history), 'current' => (int) end($history), 'projected' => $this->project(array_map(intval(...), $history), $ahead)];
    }

    /**
     * Project the platform's daily AI spend in cents, with the first day it reaches the platform's daily budget when one is set.
     *
     * @return array{history_days: int, projected: list<array{date: string, value: int}>, daily_budget: ?int, budget_reached_on: ?string}
     */
    public function aiSpend(int $ahead): array
    {
        $projected = $this->project($this->dailySpend(30), $ahead);
        $budgetUsd = Cast::float(config('billing.guardrails.platform_daily_budget_usd', 0));
        $budget = $budgetUsd > 0 ? (int) round($budgetUsd * 100) : null;
        $reached = $budget === null ? null : array_find($projected, fn (array $point): bool => $point['value'] >= $budget);

        return ['history_days' => 30, 'projected' => $projected, 'daily_budget' => $budget, 'budget_reached_on' => $reached['date'] ?? null];
    }

    /**
     * Record today's revenue and spend forecasts, and fill in what really happened on every recorded day that has passed.
     *
     * @return array{recorded: int, scored: int}
     */
    public function record(int $ahead = 30): array
    {
        $today = CarbonImmutable::today();
        $recorded = 0;

        foreach ([ForecastKind::Revenue->value => $this->mrr($ahead)['projected'], ForecastKind::Spend->value => $this->aiSpend($ahead)['projected']] as $kind => $points) {
            foreach ($points as $point) {
                Forecast::query()->updateOrCreate(['kind' => $kind, 'made_on' => $today, 'target_date' => CarbonImmutable::parse($point['date'])], ['value' => $point['value']]);
                $recorded++;
            }
        }

        return ['recorded' => $recorded, 'scored' => $this->score()];
    }

    /**
     * Fill in the actual value of every recorded forecast whose day has passed.
     */
    private function score(): int
    {
        $due = Forecast::query()->whereNull('actual')->whereDate('target_date', '<', now()->toDateString())->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $from = $due->sortBy(fn (Forecast $forecast): string => $forecast->target_date->toDateString())->firstOrFail()->target_date;
        $to = now()->subDay();
        $mrr = array_column($this->revenue->series($from, $to), 'mrr', 'date');
        $spend = $this->spendByDay($from, $to);

        foreach ($due as $forecast) {
            $date = $forecast->target_date->toDateString();
            $forecast->update(['actual' => $forecast->kind === ForecastKind::Revenue ? ($mrr[$date] ?? 0) : ($spend[$date] ?? 0)]);
        }

        return $due->count();
    }

    /**
     * Get the platform's AI spend per day in cents, oldest first, for the last days.
     *
     * @return list<int>
     */
    private function dailySpend(int $days): array
    {
        $byDay = $this->spendByDay(now()->subDays($days - 1), now());
        $history = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $history[] = $byDay[now()->subDays($i)->toDateString()] ?? 0;
        }

        return $history;
    }

    /**
     * Get the platform's AI spend in cents for each day that had any, keyed by date.
     *
     * @return array<string, int>
     */
    private function spendByDay(CarbonInterface $from, CarbonInterface $to): array
    {
        $byDay = [];

        foreach (ModelUsageDaily::query()->where('date', '>=', $from->toDateString())->where('date', '<', $to->toImmutable()->addDay()->toDateString())->where('own_key', false)->selectRaw('date, sum(provider_cost_usd) as cost')->groupBy('date')->toBase()->get() as $row) {
            $byDay[substr(Cast::string($row->date ?? ''), 0, 10)] = (int) round(Cast::float($row->cost ?? 0) * 100);
        }

        return $byDay;
    }

    /**
     * Fit on all but the last 14 values, predict those 14 and measure the error.
     *
     * @param  list<int>  $values
     *
     * @return array{mean_absolute_percent_error: ?float, predicted: int, actual: int}
     */
    private function backtest(array $values): array
    {
        $actual = array_slice($values, -14);
        $predicted = array_column($this->project(array_slice($values, 0, max(0, count($values) - 14)), count($actual)), 'value');
        $errors = [];

        foreach ($actual as $i => $value) {
            if ($value > 0 && isset($predicted[$i])) {
                $errors[] = abs($predicted[$i] - $value) / $value;
            }
        }

        return ['mean_absolute_percent_error' => $errors === [] ? null : round(array_sum($errors) / count($errors) * 100, 1), 'predicted' => array_sum($predicted), 'actual' => array_sum($actual)];
    }

    /**
     * Project daily margin: revenue a day (monthly recurring revenue over 30) less card fees and projected AI spend, in cents.
     *
     * @return list<array{date: string, revenue: int, spend: int, value: int}>
     */
    public function margin(int $ahead): array
    {
        $spend = array_column($this->aiSpend($ahead)['projected'], 'value', 'date');
        $margin = [];

        foreach ($this->mrr($ahead)['projected'] as $point) {
            $revenue = intdiv($point['value'], 30);
            $margin[] = ['date' => $point['date'], 'revenue' => $revenue, 'spend' => $spend[$point['date']] ?? 0, 'value' => $revenue - UnitEconomics::paymentFee($revenue) - ($spend[$point['date']] ?? 0)];
        }

        return $margin;
    }

    /**
     * Test the forecasts against what happened: refit on the 30 days before the last 14 and compare, and judge the recorded forecasts made one and seven days ahead over the last 30 days.
     *
     * @return array{revenue: array{mean_absolute_percent_error: ?float, predicted: int, actual: int}, spend: array{mean_absolute_percent_error: ?float, predicted: int, actual: int}, recorded: list<array{kind: string, days_ahead: int, samples: int, mean_absolute_percent_error: ?float}>}
     */
    public function accuracy(): array
    {
        $mrr = array_map(intval(...), array_column($this->revenue->series(now()->subDays(43), now()), 'mrr'));
        $spend = $this->dailySpend(44);

        return ['revenue' => $this->backtest($mrr), 'spend' => $this->backtest($spend), 'recorded' => $this->recordedAccuracy(30)];
    }

    /**
     * Judge the recorded forecasts made one and seven days ahead whose day fell in the last days.
     *
     * @return list<array{kind: string, days_ahead: int, samples: int, mean_absolute_percent_error: ?float}>
     */
    private function recordedAccuracy(int $days): array
    {
        $scored = Forecast::query()->whereNotNull('actual')->whereDate('target_date', '>=', now()->subDays($days)->toDateString())->get();
        $rows = [];

        foreach (ForecastKind::cases() as $kind) {
            foreach ([1, 7] as $ahead) {
                $samples = $scored->filter(fn (Forecast $forecast): bool => $forecast->kind === $kind && (int) $forecast->made_on->diffInDays($forecast->target_date) === $ahead);
                $errors = $samples->filter(fn (Forecast $forecast): bool => $forecast->actual > 0)
                    ->map(fn (Forecast $forecast): float => abs($forecast->value - (int) $forecast->actual) / (int) $forecast->actual);

                $rows[] = ['kind' => $kind->value, 'days_ahead' => $ahead, 'samples' => $samples->count(), 'mean_absolute_percent_error' => $errors->isEmpty() ? null : round((float) $errors->avg() * 100, 1)];
            }
        }

        return $rows;
    }

    /**
     * Get workspaces that will run out of credits within some days at their recent rate.
     *
     * @return list<array{workspace_id: string, name: string, balance: int, daily_use: float, days_left: float}>
     */
    public function creditRunOut(int $withinDays): array
    {
        $rows = CreditTransaction::query()->where('created_at', '>=', now()->subDays(7))->selectRaw('workspace_id, sum(credits) as used')->groupBy('workspace_id')->toBase()->get();
        $result = [];

        foreach ($rows as $row) {
            $daily = Cast::float($row->used ?? 0) / 7;
            $workspace = Workspace::query()->find(Cast::string($row->workspace_id ?? ''));

            if ($daily <= 0 || ! $workspace instanceof Workspace) {
                continue;
            }

            $balance = $this->wallet->balance($workspace);
            $daysLeft = round(max(0, $balance) / $daily, 1);

            if ($daysLeft <= $withinDays) {
                $result[] = ['workspace_id' => $workspace->id, 'name' => $workspace->name, 'balance' => $balance, 'daily_use' => round($daily, 1), 'days_left' => $daysLeft];
            }
        }

        usort($result, fn (array $a, array $b): int => $a['days_left'] <=> $b['days_left']);

        return $result;
    }

    /**
     * Fit a straight line to daily values and extend it.
     *
     * @param  list<int>  $history
     *
     * @return list<array{date: string, value: int}>
     */
    private function project(array $history, int $ahead): array
    {
        $n = count($history);

        if ($n === 0) {
            return [];
        }

        $meanX = ($n - 1) / 2;
        $meanY = array_sum($history) / $n;
        $num = 0.0;
        $den = 0.0;

        foreach ($history as $x => $y) {
            $num += ($x - $meanX) * ($y - $meanY);
            $den += ($x - $meanX) ** 2;
        }

        $slope = $den === 0.0 ? 0.0 : $num / $den;
        $projected = [];

        for ($i = 1; $i <= $ahead; $i++) {
            $projected[] = ['date' => now()->addDays($i)->toDateString(), 'value' => max(0, (int) round($meanY + $slope * ($n - 1 + $i - $meanX)))];
        }

        return $projected;
    }
}
