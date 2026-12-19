<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a subscription started another period. */
final class SubscriptionRenewed extends AppNotification
{
    public function __construct(Workspace $workspace)
    {
        parent::__construct(
            type: NotificationType::SubscriptionRenewed,
            title: "Your subscription for {$workspace->name} renewed",
            body: 'Your plan continues for another period.',
            data: [],
            workspaceId: $workspace->id,
        );
    }
}
