<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Models\Workspaces\Workspace;

/** Change a workspace's settings. */
final readonly class UpdateWorkspace
{
    /**
     * Save the given settings.
     *
     * @param  array{name?: string, timezone?: string}  $settings
     */
    public function handle(Workspace $workspace, array $settings): Workspace
    {
        $workspace->update($settings);

        return $workspace;
    }
}
