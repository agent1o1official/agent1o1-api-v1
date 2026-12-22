<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;

/** Suspend the workspaces someone owns that others can get into, until support has checked who they are. */
final readonly class SuspendSharedWorkspaces
{
    private const string REASON = 'Under review: the owner had not verified their email when the account was claimed through Google or GitHub. Contact support.';

    /** Suspend them, keeping every member and record; a super admin can restore each one. */
    public function handle(User $owner): void
    {
        $shared = Workspace::query()
            ->where('owner_id', $owner->id)
            ->whereNull('suspended_at')
            ->whereHas('users', fn (Builder $users): Builder => $users->whereKeyNot($owner->id))
            ->get();

        foreach ($shared as $workspace) {
            $workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => self::REASON])->save();

            User::query()->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);
        }
    }
}
