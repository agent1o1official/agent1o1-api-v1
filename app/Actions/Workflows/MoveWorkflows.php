<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;

/** Move a workspace's workflows into a folder, or out of every folder. */
final readonly class MoveWorkflows
{
    /**
     * Move them.
     *
     * @param  array<array-key, mixed>  $workflowIds
     */
    public function handle(Workspace $workspace, array $workflowIds, ?string $folderId): void
    {
        Workflow::query()->where('workspace_id', $workspace->id)->whereIn('id', $workflowIds)->update(['folder_id' => $folderId]);
    }
}
