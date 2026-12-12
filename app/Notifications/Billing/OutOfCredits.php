<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a workspace has run out of credits. */
final class OutOfCredits extends AppNotification
{
    public function __construct(string $workspaceId, string $workspaceName)
    {
        parent::__construct(
            type: NotificationType::CreditsExhausted,
            title: "{$workspaceName} is out of credits",
            body: "{$workspaceName} has used all of its credits, so new work won't start.",
            workspaceId: $workspaceId,
        );
    }
}
