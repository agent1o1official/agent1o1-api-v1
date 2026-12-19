<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a failed payment went through after all. */
final class PaymentRecovered extends AppNotification
{
    public function __construct(Workspace $workspace)
    {
        parent::__construct(
            type: NotificationType::PaymentRecovered,
            title: "Payment for {$workspace->name} went through",
            body: 'Your payment method was charged and your plan is back in full.',
            data: [],
            workspaceId: $workspace->id,
        );
    }
}
