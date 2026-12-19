<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Revenue\RevenueMetrics;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Integrations\Nodes\Cast;

/** Straight-line forecasts from the last weeks: where monthly revenue and AI spend are heading, and which workspaces will run out of credits soon. */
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
     * Get the platform's AI spend per day in cents, oldest first, for the last days.
     *
     * @return list<int>
     */
    private function dailySpend(int $days): array
    {
        $byDay = [];

        foreach (ModelUsageDaily::query()->where('date', '>=', now()->subDays($days - 1)->toDateString())->where('own_key', false)->selectRaw('date, sum(provider_cost_usd) as cost')->groupBy('date')->toBase()->get() as $row) {
            $byDay[substr(Cast::string($row->date ?? ''), 0, 10)] = (int) round(Cast::float($row->cost ?? 0) * 100);
        }

        $history = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $history[] = $byDay[now()->subDays($i)->toDateString()] ?? 0;
        }

        return $history;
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
     * Test the forecasts against what happened: fit on the 30 days before the last 14, predict those 14, and compare.
     *
     * @return array<string, array{mean_absolute_percent_error: ?float, predicted: int, actual: int}>
     */
    public function accuracy(): array
    {
        $mrr = array_map(intval(...), array_column($this->revenue->series(now()->subDays(43), now()), 'mrr'));
        $spend = $this->dailySpend(44);

        return ['revenue' => $this->backtest($mrr), 'spend' => $this->backtest($spend)];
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
