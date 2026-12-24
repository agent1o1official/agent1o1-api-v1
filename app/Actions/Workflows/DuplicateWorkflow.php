<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use Illuminate\Support\Facades\DB;

/** Copy a workflow into a new draft in the same folder, carrying its current graph over. */
final readonly class DuplicateWorkflow
{
    public function __construct(
        private CreateWorkflow $createWorkflow,
        private ReplaceWorkflowGraph $replaceGraph,
    ) {}

    /**
     * Duplicate it.
     *
     * @throws PlanLimitExceeded
     * @throws WorkflowInvalid
     */
    public function handle(Workflow $workflow, User $creator): Workflow
    {
        return DB::transaction(function () use ($workflow, $creator): Workflow {
            $copy = $this->createWorkflow->handle($workflow->workspace, ['name' => "{$workflow->name} (copy)", 'description' => $workflow->description, 'folder_id' => $workflow->folder_id, ...$workflow->input_schema === null ? [] : ['input_schema' => $workflow->input_schema]], $creator);

            $this->replaceGraph->handle($copy, $workflow->editorGraph());

            return $copy;
        });
    }
}
