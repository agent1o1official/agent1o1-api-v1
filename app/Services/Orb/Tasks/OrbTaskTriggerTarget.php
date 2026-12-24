<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Actions\Orb\RunTask;
use App\Contracts\Triggers\ForgivesMissedRuns;
use App\Contracts\Triggers\PrivateTarget;
use App\Contracts\Triggers\TriggerTarget;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Triggers\TriggerTargetMissing;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Let schedules and events start Orb's tasks: an active task runs while its member can use Orb and hasn't paused their scheduled tasks. */
final readonly class OrbTaskTriggerTarget implements ForgivesMissedRuns, PrivateTarget, TriggerTarget
{
    private const int EVENT_CHARS = 20000;

    public function __construct(private RunTask $run) {}

    /** Get the target type. */
    public function type(): string
    {
        return TaskSchedules::TARGET;
    }

    /** Determine whether the workspace has the task. */
    public function exists(Workspace $workspace, string $id): bool
    {
        return Task::query()->where('workspace_id', $workspace->id)->whereKey($id)->exists();
    }

    /** Get the task's title. */
    public function name(Trigger $trigger): ?string
    {
        return $this->task($trigger)?->title;
    }

    /** Determine whether the task can run: active, its member can use Orb, and their schedules aren't paused; a one-time reminder comes through a pause. */
    public function canRun(Trigger $trigger): bool
    {
        $task = $this->task($trigger);

        return $task instanceof Task
            && $task->isActive()
            && $task->workspace->allows($task->user, Permission::AssistantUse)
            && (filled($trigger->config['run_once_at'] ?? null) || ! OrbSettings::schedulesPaused($task->workspace_id, $task->user_id));
    }

    /** Determine whether the task has a run that hasn't finished. */
    public function isAlreadyRunning(Trigger $trigger): bool
    {
        return $this->runs($trigger)->whereIn('status', RunStatus::inFlight())->exists();
    }

    /** Count the task's runs executing now. */
    public function activeRuns(Trigger $trigger): int
    {
        return $this->runs($trigger)->whereIn('status', [RunStatus::Pending, RunStatus::Running])->count();
    }

    /**
     * Run the task for its slot, or for the event it watches for, whose content Orb reads as data.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws TriggerTargetMissing
     */
    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string
    {
        $task = $this->task($trigger) ?? throw new TriggerTargetMissing($trigger->id);
        $slot = Cast::string($payload['scheduled_at'] ?? '');

        $prompt = match (true) {
            $trigger->type !== TriggerType::Schedule => "What this task waits for just happened. Do the task for it now.\n\n".UntrustedContent::wrap('event', Str::limit(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}', self::EVENT_CHARS)),
            $slot === '' => 'Run this task now.',
            default => "It's time for this scheduled task (due {$slot}). Do it now.",
        };

        return $this->run->handle($task, $trigger->type->value, $payload, $prompt)->id;
    }

    /**
     * Get no extra settings.
     *
     * @return array<string, mixed>
     */
    public function configRules(): array
    {
        return [];
    }

    /** Find the trigger's task in its own workspace. */
    private function task(Trigger $trigger): ?Task
    {
        return Task::query()->where('workspace_id', $trigger->workspace_id)->with(['workspace', 'user'])->find($trigger->target_id);
    }

    /**
     * Get the task's runs.
     *
     * @return Builder<Run>
     */
    private function runs(Trigger $trigger): Builder
    {
        return Run::query()->where('runnable_type', TaskSchedules::TARGET)->where('runnable_id', $trigger->target_id);
    }
}
