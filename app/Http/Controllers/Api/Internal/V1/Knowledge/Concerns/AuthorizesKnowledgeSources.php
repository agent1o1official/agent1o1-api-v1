<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge\Concerns;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\Gate;

/** Check who may see or change a knowledge source: a private one is its owner's alone. */
trait AuthorizesKnowledgeSources
{
    /** Stop unless the member may see the source. */
    protected function authorizeView(Workspace $workspace, KnowledgeSource $source, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        abort_if($source->workspace_id !== $workspace->id || ($source->isPrivate() && $source->owner_id !== $user->id), 404);
    }

    /** Stop unless the member may change the source: a shared one needs agent.manage. */
    protected function authorizeChange(Workspace $workspace, KnowledgeSource $source, User $user): void
    {
        $this->authorizeView($workspace, $source, $user);

        if (! $source->isPrivate()) {
            Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        }
    }
}
