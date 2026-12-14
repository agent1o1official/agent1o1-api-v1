<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Intelligence\UnitEconomics;
use App\Services\Billing\Guardrails\CostGuard;
use App\Services\Integrations\Nodes\Cast;

/**
 * Watch what the platform pays model providers and say when it looks wrong: spend near a budget, a workspace costing far more than usual or nearly what it pays.
 *
 * It only reports, except that a free or trial workspace that spikes is paused
 * until the end of the day while auto-throttle is on, since it pays nothing
 * and is the likeliest abuse. As fresh as the last usage rollup.
 *
 * @phpstan-type Finding array{code: string, message: string, workspace_id: ?string}
 */
final readonly class SpendGuard
{
    public function __construct(private CostGuard $costs, private UnitEconomics $economics) {}

    /**
     * Get what looks wrong now.
     *
     * @return list<Finding>
     */
    public function findings(): array
    {
        return [...$this->budget(), ...$this->workspaces(), ...$this->hourly(), ...$this->margins()];
    }

    /** Pause a free or trial workspace a finding is about, until the end of the day; true when it did. */
    public function throttleIfUnpaid(?string $workspaceId): bool
    {
        if ($workspaceId === null || ! config()->boolean('model_operations.workspace.auto_throttle', true)) {
            return false;
        }

        $workspace = Workspace::query()->find($workspaceId);

        if (! $workspace instanceof Workspace) {
            return false;
        }

        $subscription = $workspace->activeSubscription();
        $unpaid = (! $subscription instanceof Subscription && ! $workspace->activePlanGrant() instanceof PlanGrant) || $subscription?->onTrial() === true;

        if ($unpaid) {
            $this->costs->throttle($workspace, now()->endOfDay());
        }

        return $unpaid;
    }

    /**
     * Compare today's spend with the daily budget.
     *
     * @return list<Finding>
     */
    private function budget(): array
    {
        $budget = config('model_operations.budget.daily_usd');

        if (! is_numeric($budget) || $budget <= 0) {
            return [];
        }

        $spent = Cast::float(ModelUsageDaily::query()->whereDate('date', today()->toDateString())->where('own_key', false)->sum('provider_cost_usd'));

        return match (true) {
            $spent >= $budget => [$this->finding('spend_over_budget', sprintf('Model spend today is $%.2f, over the $%.2f daily budget.', $spent, $budget))],
            $spent >= $budget * config()->float('model_operations.budget.warn_ratio', 0.8) => [$this->finding('spend_near_budget', sprintf('Model spend today is $%.2f, %d%% of the $%.2f daily budget.', $spent, (int) round($spent / $budget * 100), $budget))],
            default => [],
        };
    }

    /**
     * Find workspaces over the daily limit or far above their weekly average.
     *
     * @return list<Finding>
     */
    private function workspaces(): array
    {
        $limit = config('model_operations.workspace.daily_usd');
        $limit = is_numeric($limit) && $limit > 0 ? (float) $limit : null;
        $today = $this->costByWorkspace(today()->toDateString(), today()->toDateString());

        if ($today === []) {
            return [];
        }

        $week = $this->costByWorkspace(today()->subDays(7)->toDateString(), today()->subDay()->toDateString());
        $names = Workspace::query()->whereIn('id', array_keys($today))->pluck('name', 'id')->all();
        $findings = [];

        foreach ($today as $id => $cost) {
            $average = ($week[$id] ?? 0.0) / 7;
            $name = Cast::string($names[$id] ?? $id);

            if ($limit !== null && $cost >= $limit) {
                $findings[] = $this->finding('workspace_over_daily_limit', sprintf('Workspace "%s" has cost $%.2f today, over the $%.2f a workspace should cost in a day.', $name, $cost, $limit), $id);
            } elseif ($cost >= config()->float('model_operations.workspace.spike_min_usd', 5) && $cost >= config()->float('model_operations.workspace.spike_factor', 5) * $average) {
                $findings[] = $this->finding('workspace_spend_spike', $average > 0
                    ? sprintf('Workspace "%s" has cost $%.2f today, %.1f times its daily average of $%.2f this past week.', $name, $cost, $cost / $average, $average)
                    : sprintf('Workspace "%s" has cost $%.2f today and had no model spend this past week.', $name, $cost), $id);
            }
        }

        return $findings;
    }

    /**
     * Find workspaces over the hourly limit, from the call ledger.
     *
     * @return list<Finding>
     */
    private function hourly(): array
    {
        $limit = config('model_operations.workspace.hourly_usd');

        if (! is_numeric($limit) || $limit <= 0) {
            return [];
        }

        $findings = [];

        foreach (AiCallEvent::query()->where('occurred_at', '>=', now()->subHour())->where('own_key', false)->whereNotNull('workspace_id')->selectRaw('workspace_id, sum(provider_cost_usd) as cost')->groupBy('workspace_id')->toBase()->get() as $row) {
            $cost = Cast::float($row->cost ?? 0);

            if ($cost >= $limit) {
                $findings[] = $this->finding('workspace_over_hourly_limit', sprintf('A workspace has cost $%.2f in the last hour, over the $%.2f a workspace should cost in an hour.', $cost, $limit), Cast::string($row->workspace_id ?? ''));
            }
        }

        return $findings;
    }

    /**
     * Find paying workspaces whose AI cost this month is close to what they pay.
     *
     * @return list<Finding>
     */
    private function margins(): array
    {
        $ratio = config()->float('model_operations.workspace.margin_cost_ratio', 0.8);
        $minimum = config()->float('model_operations.workspace.margin_min_usd', 5) * 100;
        $findings = [];

        if ($ratio <= 0) {
            return [];
        }

        foreach ($this->economics->customers(max(1, (int) today()->day), PHP_INT_MAX) as $customer) {
            if ($customer['revenue_cents'] > 0 && $customer['ai_cost_cents'] >= $minimum && $customer['ai_cost_cents'] >= $ratio * $customer['revenue_cents']) {
                $findings[] = $this->finding('workspace_over_margin', sprintf('Workspace "%s" has cost $%.2f this month against $%.2f it pays.', $customer['name'] ?? $customer['workspace_id'], $customer['ai_cost_cents'] / 100, $customer['revenue_cents'] / 100), $customer['workspace_id']);
            }
        }

        return $findings;
    }

    /**
     * Sum the platform's provider cost per workspace between two dates.
     *
     * @return array<string, float>
     */
    private function costByWorkspace(string $from, string $to): array
    {
        $costs = [];

        foreach (ModelUsageDaily::query()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->where('own_key', false)->selectRaw('workspace_id, sum(provider_cost_usd) as cost')->groupBy('workspace_id')->toBase()->get() as $row) {
            $cost = Cast::float($row->cost ?? 0);

            if ($cost > 0) {
                $costs[Cast::string($row->workspace_id ?? '')] = $cost;
            }
        }

        return $costs;
    }

    /**
     * Make a finding.
     *
     * @return Finding
     */
    private function finding(string $code, string $message, ?string $workspaceId = null): array
    {
        return ['code' => $code, 'message' => $message, 'workspace_id' => $workspaceId];
    }
}
