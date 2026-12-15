<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a subscription payment failed and what stops until it goes through. */
final class PaymentFailed extends AppNotification
{
    public function __construct(Workspace $workspace)
    {
        parent::__construct(
            type: NotificationType::PaymentFailed,
            title: "A payment for {$workspace->name} failed",
            body: 'We could not charge your payment method. Paid features are paused until a payment goes through, so new work may be refused. Update your payment method to get them back.',
            data: [],
            workspaceId: $workspace->id,
        );
    }
}
