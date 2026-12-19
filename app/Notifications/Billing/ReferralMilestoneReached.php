<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell a referrer they reached a milestone: that many people they brought now pay. */
final class ReferralMilestoneReached extends AppNotification
{
    /** Create a new notification instance. */
    public function __construct(int $milestone)
    {
        parent::__construct(
            type: NotificationType::ReferralMilestoneReached,
            title: "You reached {$milestone} paying referrals",
            body: "{$milestone} people you brought now pay. Your milestone reward is on its way.",
            data: ['milestone' => $milestone],
        );
    }
}
