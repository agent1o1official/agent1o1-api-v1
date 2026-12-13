<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Workflows\BuilderSessionStatus;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Workflows\BuilderConflict;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderSession;
use Illuminate\Support\Facades\DB;

/**
 * Save a session's draft as a workflow's draft, creating the workflow the first time; publishing stays a separate step.
 *
 * The session is locked throughout, so two promotes can't both create a
 * workflow, and a draft the workflow refuses leaves nothing half made.
 */
final readonly class PromoteBuilderSession
{
    public function __construct(
        private CreateWorkflow $createWorkflow,
        private ReplaceWorkflowGraph $replaceGraph,
    ) {}

    /**
     * Promote it; overwrite replaces a workflow draft edited outside the session.
     *
     * @throws BuilderConflict
     * @throws WorkflowInvalid
     * @throws PlanLimitExceeded
     */
    public function handle(WorkflowBuilderSession $session, User $by, ?string $name = null, bool $overwrite = false): Workflow
    {
        return DB::transaction(function () use ($session, $by, $name, $overwrite): Workflow {
            $locked = WorkflowBuilderSession::query()->lockForUpdate()->findOrFail($session->id);
            $locked->assertEditable();
            $locked->failStaleReplies();

            if ($locked->hasReplyInFlight()) {
                throw BuilderConflict::replyInProgress();
            }

            $workflow = $locked->workflow_id !== null ? Workflow::query()->lockForUpdate()->find($locked->workflow_id) : null;

            if (! $workflow instanceof Workflow) {
                $workflow = $this->createWorkflow->handle($locked->workspace, ['name' => filled($name) ? $name : $locked->title], $by);
            } elseif (! $overwrite && $locked->workflow_graph_hash !== null && $workflow->graphFingerprint() !== $locked->workflow_graph_hash) {
                throw BuilderConflict::workflowChanged();
            }

            $this->replaceGraph->handle($workflow, $locked->currentGraph());
            $workflow->refresh();

            $locked->update(['workflow_id' => $workflow->id, 'workflow_graph_hash' => $workflow->graphFingerprint(), 'status' => BuilderSessionStatus::Promoted]);
            $session->setRawAttributes($locked->getAttributes(), sync: true);

            return $workflow;
        });
    }
}
