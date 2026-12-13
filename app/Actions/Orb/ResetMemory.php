<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Models\Auth\User;
use App\Models\Runtime\Memory;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;

/** Forget everything Orb remembers about a member in a workspace. */
final readonly class ResetMemory
{
    /** Forget it all, getting how many facts went. */
    public function handle(Workspace $workspace, User $user): int
    {
        return Cast::int(Memory::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('scope', "orb:{$workspace->id}")->delete());
    }
}
