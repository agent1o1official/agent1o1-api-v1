<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell the new owner, the previous one and the admins that a workspace changed hands. */
final class OwnershipTransferred extends AppNotification
{
    /** Create a new notification instance. */
    public function __construct(Workspace $workspace, string $newOwnerName, string $previousOwnerName)
    {
        parent::__construct(
            type: NotificationType::OwnershipTransferred,
            title: "{$newOwnerName} now owns {$workspace->name}",
            body: "{$previousOwnerName} transferred the workspace to {$newOwnerName} and stays on as an admin.",
            workspaceId: $workspace->id,
        );
    }
}
