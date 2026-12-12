<?php

declare(strict_types=1);

namespace App\Listeners\Triggers;

use App\Enums\Triggers\TriggerType;
use App\Events\Workspaces\WorkspaceTimezoneChanged;
use App\Models\Triggers\Trigger;

/** Move each schedule that runs in the workspace's timezone, having none of its own, to its new next run. */
final readonly class RescheduleWorkspaceTriggers
{
    /** Handle the event. */
    public function handle(WorkspaceTimezoneChanged $event): void
    {
        $schedules = Trigger::query()->where('workspace_id', $event->workspace->id)->where('type', TriggerType::Schedule)->where('is_active', true);

        foreach ($schedules->lazyById(100) as $trigger) {
            if (is_string($trigger->config['timezone'] ?? null) && $trigger->config['timezone'] !== '') {
                continue;
            }

            $trigger->setRelation('workspace', $event->workspace);
            $trigger->forceFill(['next_run_at' => $trigger->nextRun(now(), allowCurrentMinute: true)])->save();
        }
    }
}
