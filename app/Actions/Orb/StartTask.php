<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskPreset;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Orb\Task;
use App\Models\Runs\Run;

/** Start on a task as soon as it is added or accepted; one with a schedule waits for its time, and a handed-over customer for its owner. */
final readonly class StartTask
{
    public function __construct(private RunTask $run) {}

    /** Start it, or get null when it waits or the workspace has no credits; the task stays on the list either way. */
    public function handle(Task $task): ?Run
    {
        if (! $task->isActive() || $task->trigger_id !== null || $task->preset === TaskPreset::MeetingPrep || $task->origin === TaskOrigin::Handoff) {
            return null;
        }

        try {
            return $this->run->handle($task->loadMissing('thread.runtimeSession'), TriggerType::Manual->value, [], 'This task was just added. Start on it now and do as much as you can. If it is something only they can do, say in one line how you can help.');
        } catch (InsufficientCredits) {
            return null;
        }
    }
}
