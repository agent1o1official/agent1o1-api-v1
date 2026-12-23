<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;

/** Pin data to a workflow step, used in place of running it while testing. */
final readonly class PinNodeData
{
    /**
     * Pin it.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function handle(Workflow $workflow, WorkflowNode $node, User $user, array $data): WorkflowNode
    {
        $node->forceFill(['pinned_data' => $data, 'pinned_at' => now(), 'pinned_by' => $user->id])->save();
        $workflow->forceFill(['has_unpublished_changes' => true])->save();

        return $node;
    }
}
