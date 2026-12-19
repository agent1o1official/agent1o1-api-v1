<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

/** Let a member leave a workspace. */
final readonly class LeaveWorkspace
{
    public function __construct(
        private RemoveMember $removeMember,
    ) {}

    /**
     * Leave; the owner has to hand the workspace over first.
     *
     * @throws AuthorizationException
     */
    public function handle(Workspace $workspace, User $user): void
    {
        if ($workspace->owner_id === $user->id) {
            throw new AuthorizationException('Transfer ownership before leaving this workspace.');
        }

        $this->removeMember->handle($workspace->members()->where('user_id', $user->id)->firstOrFail());
    }
}
