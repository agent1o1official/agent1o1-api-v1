<?php

declare(strict_types=1);

namespace App\Listeners\Billing;

use App\Enums\Billing\ReferralStatus;
use App\Models\Auth\User;
use App\Models\Billing\Referral;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Auth\Events\Verified;

/** Move a referral on as soon as the person who joined confirms their email, instead of at the next pass. */
final readonly class AdvanceReferralOnVerified
{
    public function __construct(private Referrals $referrals) {}

    /** Handle the event. */
    public function handle(Verified $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $referral = Referral::query()->with(['program', 'referrer', 'referred'])->where('referred_id', $event->user->id)->where('status', ReferralStatus::Pending)->first();

        if ($referral instanceof Referral) {
            $this->referrals->advance($referral);
        }
    }
}
