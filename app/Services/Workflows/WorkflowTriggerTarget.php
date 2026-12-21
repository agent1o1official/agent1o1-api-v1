<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Actions\Workflows\StartWorkflowRun;
use App\Contracts\Triggers\TriggerTarget;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Triggers\TriggerTargetMissing;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;

/** Let triggers start workflows: a published workflow in the trigger's workspace runs from the trigger's own step. */
final readonly class WorkflowTriggerTarget implements TriggerTarget
{
    public function __construct(private StartWorkflowRun $start) {}

    /** Get the target type. */
    public function type(): string
    {
        return 'workflow';
    }

    /** Determine whether the workspace has the workflow. */
    public function exists(Workspace $workspace, string $id): bool
    {
        return Workflow::query()->where('workspace_id', $workspace->id)->visible()->whereKey($id)->exists();
    }

    /** Get the workflow's name. */
    public function name(Trigger $trigger): ?string
    {
        return $this->workflow($trigger)?->name;
    }

    /** Determine whether the workflow can run: it is there and published. */
    public function canRun(Trigger $trigger): bool
    {
        return $this->workflow($trigger)?->isPublished() ?? false;
    }

    /** Determine whether the workflow has a run that hasn't finished. */
    public function isAlreadyRunning(Trigger $trigger): bool
    {
        return Run::query()->where('workflow_id', $trigger->target_id)->whereIn('status', RunStatus::inFlight())->exists();
    }

    /** Count the workflow's runs executing now. */
    public function activeRuns(Trigger $trigger): int
    {
        return Run::query()->where('workflow_id', $trigger->target_id)->whereIn('status', [RunStatus::Pending, RunStatus::Running])->count();
    }

    /**
     * Start a run as the trigger's owner, from the trigger's own step.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws TriggerTargetMissing
     */
    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string
    {
        $workflow = $this->workflow($trigger) ?? throw new TriggerTargetMissing($trigger->id);

        return $this->start->handle($workflow, $payload, $trigger->actingUser(), $trigger->type->value, entryNodeKey: $trigger->trigger_node_key, triggerEventId: $eventId)->id;
    }

    /**
     * Get no extra settings: a workflow trigger uses the common ones.
     *
     * @return array<string, mixed>
     */
    public function configRules(): array
    {
        return [];
    }

    /** Find the trigger's workflow in its own workspace. */
    private function workflow(Trigger $trigger): ?Workflow
    {
        return Workflow::query()->where('workspace_id', $trigger->workspace_id)->find($trigger->target_id);
    }
}
