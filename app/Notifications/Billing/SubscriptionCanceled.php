<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a subscription ended. */
final class SubscriptionCanceled extends AppNotification
{
    public function __construct(Workspace $workspace)
    {
        parent::__construct(
            type: NotificationType::SubscriptionCanceled,
            title: "{$workspace->name}'s subscription has ended",
            body: 'The workspace is back on the free plan. Choose a plan any time to pick up where you left off.',
            data: [],
            workspaceId: $workspace->id,
        );
    }
}
