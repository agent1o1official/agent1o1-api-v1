<?php

declare(strict_types=1);

namespace App\Listeners\Billing;

use App\Enums\Billing\ReferralStatus;
use App\Enums\Billing\ReferralTrigger;
use App\Events\Billing\SubscriptionPaidAgain;
use App\Models\Billing\Referral;
use App\Services\Billing\Referrals\ReferralMilestones;
use App\Services\Billing\Referrals\ReferralRewards;

/** When someone who joined with a link pays for another period, earn what the programme gives for that, once per period. */
final readonly class RewardRepeatPayment
{
    public function __construct(private ReferralRewards $rewards, private ReferralMilestones $milestones) {}

    /** Handle the event. */
    public function handle(SubscriptionPaidAgain $event): void
    {
        $subscription = $event->subscription;
        $referral = Referral::query()->with(['program', 'referrer', 'referred'])->where('referred_id', $subscription->workspace->owner_id)->where('status', ReferralStatus::Converted)->first();

        if ($referral instanceof Referral) {
            $occasion = "{$subscription->id}:{$subscription->current_period_starts_at?->toDateString()}";
            $payment = $this->milestones->subscriptionPayment($subscription, $referral->countPayment($occasion));
            $this->rewards->earn($referral, ReferralTrigger::RepeatPayment, $occasion, $payment);
        }
    }
}
