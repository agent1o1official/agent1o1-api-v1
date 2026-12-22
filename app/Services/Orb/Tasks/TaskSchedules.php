<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Enums\Billing\PlanLimit;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Models\Orb\Task;
use App\Models\Triggers\Trigger;
use App\Services\Auth\Timezones;
use App\Services\Billing\PlanLimits;
use Carbon\CarbonImmutable;

/**
 * Keep when a task runs as a trigger: a schedule, so it runs on the same clock as everything else, or an event, such as a call to its webhook or a new email. It only fires while the task is active.
 *
 * @phpstan-type TaskEvent array{type: string, node_type?: ?string, node_config?: ?array<string, mixed>, credential_id?: ?string, poll_interval_minutes?: ?int}
 */
final readonly class TaskSchedules
{
    public const string TARGET = 'orb_task';

    public const string WEBHOOK = 'webhook';

    public const string APP = 'app';

    public function __construct(private PlanLimits $limits) {}

    /**
     * Set, change or clear a task's schedule; a schedule takes the place of an event.
     *
     * @param  ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}  $schedule
     *
     * @throws PlanLimitExceeded
     * @throws TaskChangeRefused
     */
    public function apply(Task $task, ?array $schedule): void
    {
        $config = array_filter([
            'cron' => $schedule['cron'] ?? null,
            'run_once_at' => $schedule['run_once_at'] ?? null,
            'timezone' => $schedule['timezone'] ?? null,
        ], filled(...));

        if (! isset($config['cron']) && ! isset($config['run_once_at'])) {
            $this->clear($task, TriggerType::Schedule);

            return;
        }

        // Schedules run on the member's clock unless they name another.
        $config['timezone'] ??= $task->loadMissing(['user', 'workspace'])->user->timezoneIn($task->workspace);
        $this->assertCanFire($task, $config);
        $this->assertCanSwitchOn($task);

        $this->triggerFor($task, TriggerType::Schedule)->forceFill(['config' => [...$config, 'if_already_running' => 'skip'], ...$this->state($task)])->save();
    }

    /**
     * Stop a schedule that would never fire from being saved as if it would.
     *
     * @param  array<string, string>  $config
     *
     * @throws TaskChangeRefused
     */
    private function assertCanFire(Task $task, array $config): void
    {
        if (Timezones::canonical($config['timezone'] ?? null) === null) {
            throw new TaskChangeRefused('That time zone is not valid.');
        }

        // A one-off time that has already run may be saved again unchanged.
        if (isset($config['run_once_at']) && ($task->trigger->config['run_once_at'] ?? null) === $config['run_once_at']) {
            return;
        }

        if (! Trigger::nextRunFor($config, now(), allowCurrentMinute: true) instanceof CarbonImmutable) {
            throw new TaskChangeRefused(isset($config['run_once_at']) ? 'That time is in the past or can\'t be read. Give a future date and time.' : 'That schedule is not a valid cron expression.');
        }
    }

    /**
     * Set, change or clear the event a task runs on; an event takes the place of a schedule.
     *
     * A webhook keeps its address when set again.
     *
     * @param  ?TaskEvent  $event
     *
     * @throws PlanLimitExceeded
     * @throws TaskChangeRefused
     */
    public function listen(Task $task, ?array $event): void
    {
        if ($event === null) {
            $this->clear($task, TriggerType::Webhook, TriggerType::Polling);

            return;
        }

        $type = $event['type'] === self::WEBHOOK ? TriggerType::Webhook : TriggerType::Polling;

        $this->assertCanSwitchOn($task);

        $trigger = $this->triggerFor($task, $type);
        $trigger->forceFill([
            'config' => $type === TriggerType::Webhook ? [] : array_filter(['node_type' => $event['node_type'] ?? null, 'node_config' => $event['node_config'] ?? [], 'poll_interval_minutes' => $event['poll_interval_minutes'] ?? null], fn (mixed $value): bool => $value !== null),
            'credential_id' => $type === TriggerType::Polling ? $event['credential_id'] ?? null : null,
            'token' => $type->usesToken() ? $trigger->token ?? Trigger::generateToken() : null,
            ...$this->state($task),
        ])->save();
    }

    /**
     * Stop here if setting this would switch on one more trigger than the plan allows.
     *
     * @throws PlanLimitExceeded
     */
    private function assertCanSwitchOn(Task $task): void
    {
        if ($task->isActive() && ! ($task->trigger->is_active ?? false)) {
            $this->limits->assertCanCreate($task->workspace, PlanLimit::ActiveTriggers);
        }
    }

    /**
     * Get the task's trigger of a type, replacing one of another type.
     *
     * @throws TaskChangeRefused
     */
    private function triggerFor(Task $task, TriggerType $type): Trigger
    {
        if ($task->trigger instanceof Trigger && $task->trigger->type === $type) {
            return $task->trigger;
        }

        if (! $task->trigger instanceof Trigger) {
            $this->ensureRoomFor($task);
        }

        $task->trigger?->delete();
        $trigger = Trigger::query()->create([
            'workspace_id' => $task->workspace_id,
            'target_type' => self::TARGET,
            'target_id' => $task->id,
            'type' => $type,
            'config' => [],
            'is_active' => false,
            'created_by' => $task->user_id,
        ]);
        $task->forceFill(['trigger_id' => $trigger->id])->save();
        $task->setRelation('trigger', $trigger);

        return $trigger;
    }

    /**
     * Stop here if the member already has as many tasks with a schedule or event as one member may.
     *
     * @throws TaskChangeRefused
     */
    private function ensureRoomFor(Task $task): void
    {
        $most = config()->integer('orb.tasks.max_scheduled_per_member');
        $scheduled = Task::query()->where('workspace_id', $task->workspace_id)->where('user_id', $task->user_id)->whereNotNull('trigger_id')->count();

        if ($scheduled >= $most) {
            throw new TaskChangeRefused("You can have up to {$most} tasks that run on a schedule or an event.");
        }
    }

    /** Remove the task's trigger when it is of one of the types. */
    private function clear(Task $task, TriggerType ...$types): void
    {
        if (! $task->trigger instanceof Trigger || ! in_array($task->trigger->type, $types, true)) {
            return;
        }

        $task->trigger->delete();
        $task->forceFill(['trigger_id' => null])->save();
        $task->setRelation('trigger', null);
    }

    /**
     * Follow a change of the task's list: off with the task, on again with it.
     *
     * A trigger the failure breaker switched off stays off through ordinary edits, such as a new title;
     * it comes back only when the member puts the task back on the Active list or sets its schedule or event again.
     *
     * @throws PlanLimitExceeded
     */
    public function sync(Task $task, bool $reactivated = false): void
    {
        $trigger = $task->trigger;

        if (! $trigger instanceof Trigger) {
            return;
        }

        if (! $task->isActive()) {
            $trigger->update(['is_active' => false]);

            return;
        }

        if ($trigger->is_active || ($trigger->disabled_reason !== null && ! $reactivated)) {
            return;
        }

        $this->limits->assertCanCreate($task->workspace, PlanLimit::ActiveTriggers);
        $trigger->forceFill($this->state($task))->save();
    }

    /**
     * Get what a trigger's switch and failure record should be for a task: on with its list, with the breaker's record cleared when it comes on.
     *
     * @return array<string, mixed>
     */
    private function state(Task $task): array
    {
        return $task->isActive()
            ? ['is_active' => true, 'consecutive_failure_count' => 0, 'consecutive_skip_count' => 0, 'disabled_reason' => null]
            : ['is_active' => false];
    }

    /**
     * Describe a task's schedule, or null when it has none.
     *
     * @return ?array{cron: ?string, run_once_at: ?string, timezone: ?string, active: bool, next_run_at: ?CarbonImmutable}
     */
    public function describe(Task $task): ?array
    {
        $trigger = $task->trigger;

        if (! $trigger instanceof Trigger || $trigger->type !== TriggerType::Schedule) {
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

    /**
     * Describe the event a task runs on, or null when it has none.
     *
     * @return ?array{type: string, webhook_url: ?string, node_type: mixed, node_config: mixed, credential_id: ?string, active: bool, disabled_reason: ?string}
     */
    public function describeEvent(Task $task): ?array
    {
        $trigger = $task->trigger;

        if (! $trigger instanceof Trigger || $trigger->type === TriggerType::Schedule) {
            return null;
        }

        return [
            'type' => $trigger->type === TriggerType::Webhook ? self::WEBHOOK : self::APP,
            'webhook_url' => $trigger->token === null ? null : route('hooks.trigger', ['token' => $trigger->token]),
            'node_type' => $trigger->config['node_type'] ?? null,
            'node_config' => $trigger->config['node_config'] ?? null,
            'credential_id' => $trigger->credential_id,
            'active' => $trigger->is_active,
            'disabled_reason' => $trigger->disabled_reason?->value,
        ];
    }
}
