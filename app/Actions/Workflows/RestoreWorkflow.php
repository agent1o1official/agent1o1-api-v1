<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Services\Billing\PlanLimits;
use App\Services\Workflows\TriggerNodeSync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Bring a workflow back from the trash, within the plan, with its published version's triggers.
 */
final readonly class RestoreWorkflow
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PlanLimits $limits, private TriggerNodeSync $triggers) {}

    /**
     * Restore it.
     *
     * A trigger that can't be made again (its account is gone, or the plan's active triggers are used up) doesn't undo the
     * restore: publishing the workflow again reports the problem where the person can fix it.
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Workflow $workflow, ?User $actor = null): Workflow
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Workflows);

        $workflow->restore();

        $nodes = $workflow->currentVersion?->graph['nodes'] ?? [];

        if ($nodes === []) {
            return $workflow;
        }

        try {
            DB::transaction(fn () => $this->triggers->sync($workflow, $nodes, $actor ?? $workflow->creator));
        } catch (WorkflowInvalid|PlanLimitExceeded $exception) {
            Log::warning('Triggers were not restored with the workflow.', ['workflow_id' => $workflow->id, 'error' => $exception->getMessage()]);
        }

        return $workflow;
    }
}
