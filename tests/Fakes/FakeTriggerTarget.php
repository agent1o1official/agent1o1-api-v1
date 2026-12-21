<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Triggers\TriggerTarget;
use App\Enums\Runs\RunStatus;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;

/** A target that starts a run of its own, standing in for a workflow. */
final class FakeTriggerTarget implements TriggerTarget
{
    /** @var array<string, string> */
    public array $workspaces = [];

    public bool $runnable = true;

    public function type(): string
    {
        return 'fake_target';
    }

    public function exists(Workspace $workspace, string $id): bool
    {
        return ($this->workspaces[$id] ?? null) === $workspace->id;
    }

    public function name(Trigger $trigger): string
    {
        return 'Fake flow';
    }

    public function canRun(Trigger $trigger): bool
    {
        return $this->runnable;
    }

    public function isAlreadyRunning(Trigger $trigger): bool
    {
        return Run::query()->where('runnable_id', $trigger->target_id)->whereIn('status', RunStatus::inFlight())->exists();
    }

    public function activeRuns(Trigger $trigger): int
    {
        return Run::query()->where('runnable_id', $trigger->target_id)->whereIn('status', [RunStatus::Pending, RunStatus::Running])->count();
    }

    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string
    {
        return Run::query()->create(['workspace_id' => $trigger->workspace_id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => $trigger->target_id, 'status' => RunStatus::Completed, 'input' => $payload, 'output' => ['echo' => $payload['name'] ?? null], 'finished_at' => now()])->id;
    }

    public function configRules(): array
    {
        return ['config.message' => ['nullable', 'string', 'max:100']];
    }
}
