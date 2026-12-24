<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Exceptions\Workflows\WorkflowNotPublished;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Runs\WorkflowRunSlots;

/**
 * Start a run of a workflow's published version, so editing the draft never changes a run in flight.
 *
 * A top-level run needs credits first; a child run is part of work its parent already started.
 */
final readonly class StartWorkflowRun
{
    public function __construct(private CreditGate $creditGate, private WorkflowRunSlots $slots) {}

    /**
     * Start it: from one trigger step when given, with breakpoints only on a manual top-level run.
     *
     * A child run is for the same person as its parent, so its steps use the same accounts.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $breakpoints
     *
     * @throws WorkflowNotPublished
     * @throws InsufficientCredits
     * @throws TooManyRunningWorkflows
     */
    public function handle(Workflow $workflow, array $input = [], ?User $triggeredBy = null, string $triggerType = 'manual', ?NodeRun $parentNode = null, ?int $loopIndex = null, ?string $entryNodeKey = null, array $breakpoints = [], ?string $versionId = null, ?string $triggerEventId = null): Run
    {
        if (! $workflow->isPublished()) {
            throw new WorkflowNotPublished;
        }

        if (! $parentNode instanceof NodeRun) {
            $this->creditGate->assertCanSpend($workflow->workspace);
        }

        $breakpoints = ! $parentNode instanceof NodeRun && $triggerType === 'manual' ? array_values(array_unique($breakpoints)) : [];

        $create = fn (): Run => Run::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'runnable_type' => Run::WORKFLOW_RUNNABLE,
            'runnable_id' => $workflow->id,
            'workflow_id' => $workflow->id,
            'workflow_version_id' => $versionId ?? $workflow->current_version_id,
            'trigger_type' => $triggerType,
            'entry_node_key' => $entryNodeKey,
            'breakpoints' => $breakpoints === [] ? null : $breakpoints,
            'input' => $input,
            'triggered_by' => $triggeredBy->id ?? $parentNode?->run->triggered_by,
            'parent_run_id' => $parentNode?->run_id,
            'parent_node_id' => $parentNode?->id,
            'loop_index' => $loopIndex,
            'trigger_event_id' => $triggerEventId,
        ])->markRunning();

        $run = $parentNode instanceof NodeRun ? $create() : $this->slots->claim($workflow->workspace, $create);

        dispatch(new DispatchNextNodesJob($run->id));

        return $run->refresh();
    }
}
