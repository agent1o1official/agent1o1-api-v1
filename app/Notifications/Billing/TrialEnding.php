<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;
use Carbon\CarbonInterface;

/** Remind owners and admins before a trial turns into a charge. */
final class TrialEnding extends AppNotification
{
    public function __construct(Workspace $workspace, CarbonInterface $endsAt)
    {
        parent::__construct(
            type: NotificationType::TrialEnding,
            title: "Your trial for {$workspace->name} ends soon",
            body: "Your trial ends on {$endsAt->toFormattedDateString()}. After that your payment method is charged and the paid plan continues.",
            data: ['ends_at' => $endsAt->toIso8601String()],
            workspaceId: $workspace->id,
        );
    }
}
