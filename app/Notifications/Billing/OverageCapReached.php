<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins the overage they allow is spent, so new work stops until they raise it. */
final class OverageCapReached extends AppNotification
{
    public function __construct(Workspace $workspace, int $limit)
    {
        parent::__construct(
            type: NotificationType::OverageCapReached,
            title: "{$workspace->name} has reached its overage limit",
            body: number_format($limit).' overage credits are spent this billing period, so new work won\'t start. Raise the limit, top up, or wait for the next period.',
            data: ['overage_credits_limit' => $limit],
            workspaceId: $workspace->id,
        );
    }
}
