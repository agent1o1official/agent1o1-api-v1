<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a workspace has used a share of its monthly credits. */
final class CreditsRunningLow extends AppNotification
{
    public function __construct(string $workspaceId, string $workspaceName, public readonly int $percent)
    {
        parent::__construct(
            type: NotificationType::CreditsLow,
            title: "{$workspaceName} has used {$percent}% of its credits",
            body: "{$workspaceName} has used {$percent}% of this month's credits.\nBuy a credit pack, turn on overage or upgrade to keep things running.",
            data: ['percent' => $percent],
            workspaceId: $workspaceId,
        );
    }
}
