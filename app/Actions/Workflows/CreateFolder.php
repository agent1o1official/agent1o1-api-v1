<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Folder;
use App\Models\Workspaces\Workspace;

/** Create a folder of workflows or agents. */
final readonly class CreateFolder
{
    /**
     * Create it.
     *
     * @param  array{name: string, type: string, color?: ?string, parent_id?: ?string, position?: ?int}  $details
     */
    public function handle(Workspace $workspace, array $details): Folder
    {
        return Folder::query()->create([...$details, 'workspace_id' => $workspace->id]);
    }
}
