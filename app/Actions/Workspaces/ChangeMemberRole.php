<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Workspaces\WorkspaceMember;
use Illuminate\Auth\Access\AuthorizationException;

/** Change a member's role. */
final readonly class ChangeMemberRole
{
    /**
     * Give the member a new role; the owner's role never changes.
     *
     * @throws AuthorizationException
     */
    public function handle(WorkspaceMember $member, Role $role): void
    {
        if ($member->role === Role::Owner) {
            throw new AuthorizationException("The workspace owner's role cannot be changed.");
        }

        $member->update(['role' => $role]);
    }
}
