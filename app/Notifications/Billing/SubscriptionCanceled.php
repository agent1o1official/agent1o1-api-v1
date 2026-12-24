<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell owners and admins a subscription ended, and whether it was because payments kept failing, so someone who chose to cancel isn't told their card failed. */
final class SubscriptionCanceled extends AppNotification
{
    public function __construct(Workspace $workspace, bool $afterFailedPayments = false)
    {
        parent::__construct(
            type: NotificationType::SubscriptionCanceled,
            title: "{$workspace->name}'s subscription has ended",
            body: ($afterFailedPayments ? 'We could not collect a payment after several tries, so the subscription was canceled. ' : '')
                .'The workspace is back on the free plan. Choose a plan any time to pick up where you left off.',
            data: ['after_failed_payments' => $afterFailedPayments],
            workspaceId: $workspace->id,
        );
    }
}
