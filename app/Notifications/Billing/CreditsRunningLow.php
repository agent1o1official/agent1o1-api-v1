<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a workspace has used a share of its monthly credits. */
final class CreditsRunningLow extends AppNotification
{
    /**
     * Create a new notification instance.
     *
     * @param  ?array{plan_id: string, slug: string, name: string, credits_monthly: int, price_monthly: ?int}  $upgrade
     */
    public function __construct(string $workspaceId, string $workspaceName, public readonly int $percent, ?array $upgrade = null)
    {
        parent::__construct(
            type: NotificationType::CreditsLow,
            title: "{$workspaceName} has used {$percent}% of its credits",
            body: "{$workspaceName} has used {$percent}% of this month's credits.\n".($upgrade === null ? 'Buy a credit pack, turn on overage or upgrade to keep things running.' : "Buy a credit pack, turn on overage or move to {$upgrade['name']} for ".number_format($upgrade['credits_monthly']).' credits a month to keep things running.'),
            data: array_filter(['percent' => $percent, 'upgrade' => $upgrade]),
            workspaceId: $workspaceId,
        );
    }
}
