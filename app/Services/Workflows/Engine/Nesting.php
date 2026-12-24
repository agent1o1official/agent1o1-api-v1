<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;

/**
 * Keep workflows that run workflows from going on without end.
 *
 * Publishing refuses a workflow that leads back to itself; this also stops one chosen while running, or changed since.
 */
final class Nesting
{
    /** Get why a run can't start another workflow, or null when it can. */
    public function problem(Run $run, Workflow $child): ?string
    {
        $limit = config()->integer('workflows.max_nesting');
        $depth = 0;

        for ($ancestor = $run; $ancestor instanceof Run; $ancestor = $ancestor->parent_run_id === null ? null : Run::query()->find($ancestor->parent_run_id)) {
            if ($ancestor->workflow_id === $child->id) {
                return 'This step would run a workflow that is already running it, without end.';
            }

            if (++$depth >= $limit) {
                return "Workflows can run inside each other up to {$limit} deep.";
            }
        }

        return null;
    }
}
