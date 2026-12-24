<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use App\Data\Billing\GatewayCapabilities;
use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell the new owner, the previous one and the admins that a workspace changed hands. */
final class OwnershipTransferred extends AppNotification
{
    /** Create a new notification instance, with what the gateway that renews the plan can do, or null when nothing renews. */
    public function __construct(Workspace $workspace, string $newOwnerName, string $previousOwnerName, ?GatewayCapabilities $renewsThrough = null)
    {
        $payment = match ($renewsThrough?->billingPortal) {
            true => "\nThe plan keeps renewing on the payment method saved before the transfer. {$newOwnerName} should add their own in Billing.",
            false => "\nThe plan keeps renewing on the payment method saved before the transfer. To pay with their own, {$newOwnerName} should cancel it in Billing and subscribe again when it ends.",
            null => '',
        };

        parent::__construct(
            type: NotificationType::OwnershipTransferred,
            title: "{$newOwnerName} now owns {$workspace->name}",
            body: "{$previousOwnerName} transferred the workspace to {$newOwnerName} and stays on as an admin.{$payment}",
            data: ['plan_renews' => $renewsThrough instanceof GatewayCapabilities],
            workspaceId: $workspace->id,
        );
    }
}
