<?php

declare(strict_types=1);

namespace App\Policies\Workspaces;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** Decide what a user may do in a workspace, from their role. */
final class WorkspacePolicy
{
    /** Determine whether the user can see the workspace. */
    public function view(User $user, Workspace $workspace): bool
    {
        return $this->perform($user, $workspace, Permission::WorkspaceView);
    }

    /** Determine whether the user can change the workspace's settings. */
    public function update(User $user, Workspace $workspace): bool
    {
        return $this->perform($user, $workspace, Permission::WorkspaceUpdate);
    }

    /** Determine whether the user can delete the workspace. */
    public function delete(User $user, Workspace $workspace): bool
    {
        return $this->perform($user, $workspace, Permission::WorkspaceDelete);
    }

    /** Determine whether the user can hand the workspace to another member. */
    public function transferOwnership(User $user, Workspace $workspace): bool
    {
        return $this->perform($user, $workspace, Permission::WorkspaceTransfer);
    }

    /** Determine whether the user's role here has the permission; used as Gate::authorize('perform', [$workspace, $permission]). */
    public function perform(User $user, Workspace $workspace, Permission $permission): bool
    {
        return $workspace->allows($user, $permission);
    }
}
