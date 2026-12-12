<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\WorkspaceMember;
use Illuminate\Auth\Access\AuthorizationException;

/** Take a member out of a workspace. */
final readonly class RemoveMember
{
    /**
     * Remove the member, and move them out of the workspace if they were working in it; the owner can't be removed.
     *
     * @throws AuthorizationException
     */
    public function handle(WorkspaceMember $member): void
    {
        if ($member->role === Role::Owner) {
            throw new AuthorizationException('The workspace owner cannot be removed.');
        }

        User::query()
            ->whereKey($member->user_id)
            ->where('current_workspace_id', $member->workspace_id)
            ->update(['current_workspace_id' => null]);

        $member->delete();
    }
}
