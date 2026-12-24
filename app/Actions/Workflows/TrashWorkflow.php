<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Enums\Triggers\TriggerDisabledReason;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use Illuminate\Support\Facades\DB;

/**
 * Move a workflow to the trash, switching its triggers off so nothing keeps firing, polling or counting against the plan for it.
 *
 * The triggers stay, so restoring the workflow brings back the same webhook addresses and settings.
 */
final readonly class TrashWorkflow
{
    /**
     * Trash it.
     */
    public function handle(Workflow $workflow): void
    {
        DB::transaction(function () use ($workflow): void {
            Trigger::query()->with('workspace')->where('target_type', 'workflow')->where('target_id', $workflow->id)->where('is_active', true)->get()
                ->each(fn (Trigger $trigger): bool => $trigger->forceFill(['is_active' => false, 'disabled_reason' => TriggerDisabledReason::Trashed])->save());
            $workflow->delete();
        });
    }
}
