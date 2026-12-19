<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A connection between two draft steps, taken when its condition matches, or only on failure for an error edge. */
#[Fillable(['workflow_id', 'from_node_id', 'to_node_id', 'condition'])]
class WorkflowEdge extends Model
{
    use HasUuids;

    public const string ERROR_CONDITION = 'error';

    /**
     * Get the workflow.
     *
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get the step it leaves.
     *
     * @return BelongsTo<WorkflowNode, $this>
     */
    public function fromNode(): BelongsTo
    {
        return $this->belongsTo(WorkflowNode::class, 'from_node_id');
    }

    /**
     * Get the step it leads to.
     *
     * @return BelongsTo<WorkflowNode, $this>
     */
    public function toNode(): BelongsTo
    {
        return $this->belongsTo(WorkflowNode::class, 'to_node_id');
    }
}
