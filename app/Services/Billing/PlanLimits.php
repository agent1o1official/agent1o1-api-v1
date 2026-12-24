<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Workspaces\Workspace;
use Closure;

/**
 * Enforce the caps a workspace's plan puts on how many of something it has.
 *
 * Billing sits below the areas whose things it counts, so each area registers
 * its own counter (PlanLimits::countUsing) from its service provider. A limit
 * with no counter yet is not enforced.
 */
final class PlanLimits
{
    /** @var array<string, Closure(Workspace): int> */
    private array $counters = [];

    /**
     * Register how to count a limited thing in a workspace.
     *
     * @param  Closure(Workspace): int  $counter
     */
    public function countUsing(PlanLimit $limit, Closure $counter): void
    {
        $this->counters[$limit->value] = $counter;
    }

    /** Get how many the workspace has, or null when nothing counts it yet. */
    public function usage(Workspace $workspace, PlanLimit $limit): ?int
    {
        $counter = $this->counters[$limit->value] ?? null;

        return $counter === null ? null : $counter($workspace);
    }

    /**
     * Get every limit with its cap and usage, for the billing screen; a null max means unlimited.
     *
     * @return array<string, array{max: ?int, used: ?int}>
     */
    public function summary(Workspace $workspace): array
    {
        $plan = $workspace->currentPlan();
        $summary = [];

        foreach (PlanLimit::cases() as $limit) {
            $summary[$limit->value] = ['max' => $plan?->limit($limit), 'used' => $this->usage($workspace, $limit)];
        }

        return $summary;
    }

    /**
     * Stop here if creating more would go over the plan's cap.
     *
     * @throws PlanLimitExceeded
     */
    public function assertCanCreate(Workspace $workspace, PlanLimit $limit, int $count = 1): void
    {
        $max = $workspace->currentPlan()?->limit($limit);
        $used = $this->usage($workspace, $limit);

        if ($max === null || $used === null || $used + $count <= $max) {
            return;
        }

        throw new PlanLimitExceeded($limit, $max);
    }
}
