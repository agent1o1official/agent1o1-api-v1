<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins someone was removed or left. */
final class MemberRemoved extends AppNotification
{
    public function __construct(Workspace $workspace, string $memberName)
    {
        parent::__construct(
            type: NotificationType::MemberRemoved,
            title: "{$memberName} left {$workspace->name}",
            body: "{$memberName} is no longer a member.",
            data: [],
            workspaceId: $workspace->id,
        );
    }
}
