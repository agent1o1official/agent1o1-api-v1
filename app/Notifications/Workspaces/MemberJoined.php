<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins someone joined. */
final class MemberJoined extends AppNotification
{
    public function __construct(Workspace $workspace, string $memberName, string $role)
    {
        parent::__construct(
            type: NotificationType::MemberJoined,
            title: "{$memberName} joined {$workspace->name}",
            body: "{$memberName} accepted the invitation and joined as {$role}.",
            data: ['role' => $role],
            workspaceId: $workspace->id,
        );
    }
}
