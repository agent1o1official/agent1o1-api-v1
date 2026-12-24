<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a credit pack was bought. */
final class CreditPackPurchased extends AppNotification
{
    public function __construct(Workspace $workspace, int $credits)
    {
        parent::__construct(
            type: NotificationType::CreditPackPurchased,
            title: "{$credits} credits added to {$workspace->name}",
            body: "{$credits} credits were added. They never expire and are spent after your monthly credits.",
            data: ['credits' => $credits],
            workspaceId: $workspace->id,
        );
    }
}
