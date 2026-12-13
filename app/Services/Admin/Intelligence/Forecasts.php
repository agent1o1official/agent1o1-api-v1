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
     * Project the platform's daily AI spend, in cents.
     *
     * @return array{history_days: int, projected: list<array{date: string, value: int}>}
     */
    public function aiSpend(int $ahead): array
    {
        $byDay = [];

        foreach (ModelUsageDaily::query()->where('date', '>=', now()->subDays(29)->toDateString())->where('own_key', false)->selectRaw('date, sum(provider_cost_usd) as cost')->groupBy('date')->toBase()->get() as $row) {
            $byDay[substr(Cast::string($row->date ?? ''), 0, 10)] = (int) round(Cast::float($row->cost ?? 0) * 100);
        }

        $history = [];

        for ($i = 29; $i >= 0; $i--) {
            $history[] = $byDay[now()->subDays($i)->toDateString()] ?? 0;
        }

        return ['history_days' => 30, 'projected' => $this->project($history, $ahead)];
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
