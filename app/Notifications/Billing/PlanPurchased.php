<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a plan was bought. */
final class PlanPurchased extends AppNotification
{
    public function __construct(Workspace $workspace, string $planName)
    {
        parent::__construct(
            type: NotificationType::PlanPurchased,
            title: "{$workspace->name} is now on {$planName}",
            body: "Thanks for choosing {$planName}. Its credits and features are ready to use.",
            data: ['plan' => $planName],
            workspaceId: $workspace->id,
        );
    }
}
