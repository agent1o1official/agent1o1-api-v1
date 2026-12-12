<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\DB;

/** Delete a workspace. */
final readonly class DeleteWorkspace
{
    /** Remove its members and move anyone working in it out of it. */
    public function handle(Workspace $workspace): void
    {
        DB::transaction(function () use ($workspace): void {
            User::query()->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);

            $workspace->members()->delete();
            $workspace->delete();
        });
    }
}
