<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Enums\Triggers\TriggerType;
use App\Models\Orb\Task;
use App\Models\Triggers\Trigger;
use Carbon\CarbonImmutable;

/**
 * Keep a task's schedule as a schedule trigger, so scheduled tasks run on the same clock as everything else; it only fires while the task is active.
 */
final readonly class TaskSchedules
{
    public const string TARGET = 'orb_task';

    /**
     * Set, change or clear a task's schedule.
     *
     * @param  ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}  $schedule
     */
    public function apply(Task $task, ?array $schedule): void
    {
        $config = array_filter([
            'cron' => $schedule['cron'] ?? null,
            'run_once_at' => $schedule['run_once_at'] ?? null,
            'timezone' => $schedule['timezone'] ?? null,
        ], filled(...));

        if (! isset($config['cron']) && ! isset($config['run_once_at'])) {
            $task->trigger?->delete();
            $task->forceFill(['trigger_id' => null])->save();
            $task->setRelation('trigger', null);

            return;
        }

        $trigger = $task->trigger ?? new Trigger([
            'workspace_id' => $task->workspace_id,
            'target_type' => self::TARGET,
            'target_id' => $task->id,
            'type' => TriggerType::Schedule,
            'created_by' => $task->user_id,
        ]);
        $trigger->fill(['config' => [...$config, 'if_already_running' => 'skip'], 'is_active' => $task->isActive()])->save();

        $task->forceFill(['trigger_id' => $trigger->id])->save();
        $task->setRelation('trigger', $trigger);
    }

    /** Switch the schedule on while the task is active and off otherwise. */
    public function sync(Task $task): void
    {
        $task->trigger?->update(['is_active' => $task->isActive()]);
    }

    /**
     * Describe a task's schedule, or null when it has none.
     *
     * @return ?array{cron: ?string, run_once_at: ?string, timezone: ?string, active: bool, next_run_at: ?CarbonImmutable}
     */
    public function describe(Task $task): ?array
    {
        $trigger = $task->trigger;

        if (! $trigger instanceof Trigger) {
            return null;
        }

        $config = $trigger->config ?? [];

        return [
            'cron' => is_string($config['cron'] ?? null) ? $config['cron'] : null,
            'run_once_at' => is_string($config['run_once_at'] ?? null) ? $config['run_once_at'] : null,
            'timezone' => is_string($config['timezone'] ?? null) ? $config['timezone'] : null,
            'active' => $trigger->is_active,
            'next_run_at' => $trigger->is_active ? $trigger->next_run_at : null,
        ];
    }
}
