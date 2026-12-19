<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins someone's role changed. */
final class MemberRoleChanged extends AppNotification
{
    public function __construct(Workspace $workspace, string $memberName, string $previousRole, string $role)
    {
        parent::__construct(
            type: NotificationType::MemberRoleChanged,
            title: "{$memberName} is now {$role} in {$workspace->name}",
            body: "{$memberName} changed from {$previousRole} to {$role}.",
            data: ['from' => $previousRole, 'to' => $role],
            workspaceId: $workspace->id,
        );
    }
}
