<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Exceptions\Runs\RunBudgetExceeded;
use App\Models\Runs\Run;

/** Keep a run within the most credits its workspace's plan allows one run; engines check it before each step. */
final class RunBudget
{
    /**
     * Stop here when the run, or the outermost run it is inside of, has used its plan's per-run credits with everything it started.
     *
     * @throws RunBudgetExceeded
     */
    public function assertWithin(Run $run): void
    {
        if (! config()->boolean('billing.guardrails.enabled')) {
            return;
        }

        $limit = $run->workspace->currentPlan()?->maxRunCredits();
        $used = Run::query()->whereKey(array_last(Run::lineageOf($run->id)))->value('credits_accrued');
        $used = is_numeric($used) ? (int) $used : 0;

        if ($limit !== null && $used >= $limit) {
            throw new RunBudgetExceeded($limit, $used);
        }
    }
}
