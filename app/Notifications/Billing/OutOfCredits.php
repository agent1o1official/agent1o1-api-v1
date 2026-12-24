<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a workspace has run out of credits. */
final class OutOfCredits extends AppNotification
{
    /**
     * Create a new notification instance.
     *
     * @param  ?array{plan_id: string, slug: string, name: string, credits_monthly: int, price_monthly: ?int}  $upgrade
     */
    public function __construct(string $workspaceId, string $workspaceName, ?array $upgrade = null)
    {
        parent::__construct(
            type: NotificationType::CreditsExhausted,
            title: "{$workspaceName} is out of credits",
            body: "{$workspaceName} has used all of its credits, so new work won't start.",
            data: array_filter(['upgrade' => $upgrade]),
            workspaceId: $workspaceId,
        );
    }
}
