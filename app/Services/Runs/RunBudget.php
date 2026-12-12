<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Exceptions\Runs\RunBudgetExceeded;
use App\Models\Runs\Run;

/** Keep a run within the most credits its workspace's plan allows one run; engines check it before each step. */
final class RunBudget
{
    /**
     * Stop here when the run has used its plan's per-run credits.
     *
     * @throws RunBudgetExceeded
     */
    public function assertWithin(Run $run): void
    {
        if (! config()->boolean('billing.guardrails.enabled')) {
            return;
        }

        $limit = $run->workspace->currentPlan()?->maxRunCredits();
        $used = Run::query()->whereKey($run->id)->value('credits_accrued');
        $used = is_numeric($used) ? (int) $used : 0;

        if ($limit !== null && $used >= $limit) {
            throw new RunBudgetExceeded($limit, $used);
        }
    }
}
