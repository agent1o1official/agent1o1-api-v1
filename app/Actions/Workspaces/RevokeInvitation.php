<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Models\Workspaces\WorkspaceInvitation;

/** Withdraw an invitation. */
final readonly class RevokeInvitation
{
    /** Delete it, so its link stops working. */
    public function handle(WorkspaceInvitation $invitation): void
    {
        $invitation->delete();
    }
}
