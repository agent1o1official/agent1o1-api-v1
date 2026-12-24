<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins someone was invited. */
final class MemberInvited extends AppNotification
{
    public function __construct(Workspace $workspace, string $inviterName, string $email, string $role)
    {
        parent::__construct(
            type: NotificationType::MemberInvited,
            title: "{$inviterName} invited {$email} to {$workspace->name}",
            body: "{$email} was invited as {$role}.",
            data: ['email' => $email, 'role' => $role],
            workspaceId: $workspace->id,
        );
    }
}
