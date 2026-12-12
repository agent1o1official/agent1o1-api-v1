<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

/** Make a workspace the one the user works in. */
final readonly class SwitchWorkspace
{
    /**
     * Switch, if the user is a member.
     *
     * @throws AuthorizationException
     */
    public function handle(User $user, Workspace $workspace): void
    {
        if (! $workspace->roleOf($user) instanceof Role) {
            throw new AuthorizationException('You are not a member of this workspace.');
        }

        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    }
}
