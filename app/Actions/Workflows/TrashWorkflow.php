<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use Illuminate\Support\Facades\DB;

/**
 * Move a workflow to the trash, removing its triggers so nothing keeps firing, polling or counting against the plan for it.
 *
 * Restoring the workflow makes its published version's triggers again.
 */
final readonly class TrashWorkflow
{
    /**
     * Trash it.
     */
    public function handle(Workflow $workflow): void
    {
        DB::transaction(function () use ($workflow): void {
            $this->removeTriggers($workflow);
            $workflow->delete();
        });
    }

    /**
     * Remove every trigger that starts the workflow.
     */
    private function removeTriggers(Workflow $workflow): void
    {
        Trigger::query()->where('target_type', 'workflow')->where('target_id', $workflow->id)->get()->each->delete();
    }
}
