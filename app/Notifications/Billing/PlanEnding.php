<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;
use Carbon\CarbonInterface;

/** Remind owners and admins before a cancelled subscription or granted plan time runs out. */
final class PlanEnding extends AppNotification
{
    public function __construct(Workspace $workspace, string $planName, CarbonInterface $endsAt)
    {
        parent::__construct(
            type: NotificationType::PlanEnding,
            title: "Your {$planName} plan for {$workspace->name} ends soon",
            body: "It ends on {$endsAt->toFormattedDateString()}. After that the workspace moves to the free plan. Choose a plan to keep your limits.",
            data: ['ends_at' => $endsAt->toIso8601String()],
            workspaceId: $workspace->id,
        );
    }
}
