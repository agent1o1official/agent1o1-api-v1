<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Tag;
use App\Models\Workspaces\Workspace;

/** Create a workspace tag. */
final readonly class CreateTag
{
    /**
     * Create it.
     *
     * @param  array{name: string, color?: ?string}  $details
     */
    public function handle(Workspace $workspace, array $details): Tag
    {
        return Tag::query()->create([...$details, 'workspace_id' => $workspace->id]);
    }
}
