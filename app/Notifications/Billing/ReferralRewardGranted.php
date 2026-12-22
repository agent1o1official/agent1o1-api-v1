<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Billing\ReferralRewardType;
use App\Enums\Notifications\NotificationType;
use App\Models\Billing\ReferralReward;
use App\Notifications\AppNotification;

/** Tell someone a referral reward is theirs. */
final class ReferralRewardGranted extends AppNotification
{
    public function __construct(ReferralReward $reward, string $workspaceId)
    {
        parent::__construct(
            type: NotificationType::ReferralRewardGranted,
            title: 'You earned a referral reward',
            body: match (true) {
                $reward->reward === ReferralRewardType::InvoiceCredit || $reward->balance_transaction_id !== null => number_format((int) $reward->amount_cents / 100, 2).' '.config()->string('payments.currency').' comes off your next invoice.',
                $reward->reward === ReferralRewardType::TrialDays => "Your free trial will be {$reward->days} days longer.",
                $reward->plan_grant_id !== null => "{$reward->days} days on ".($reward->plan->name ?? 'a paid plan').' were added to your workspace.',
                default => number_format((int) $reward->credits).' credits were added to your workspace.',
            },
            data: ['reward_id' => $reward->id],
            workspaceId: $workspaceId,
        );
    }
}
