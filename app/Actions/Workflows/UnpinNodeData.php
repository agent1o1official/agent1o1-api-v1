<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;

/** Take the pinned data off a workflow step, so it runs again. */
final readonly class UnpinNodeData
{
    /** Unpin it. */
    public function handle(Workflow $workflow, WorkflowNode $node): WorkflowNode
    {
        $node->forceFill(['pinned_data' => null, 'pinned_at' => null, 'pinned_by' => null])->save();
        $workflow->forceFill(['has_unpublished_changes' => true])->save();

        return $node;
    }
}
