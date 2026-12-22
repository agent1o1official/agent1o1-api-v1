<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralReward;

/** A person's referral code, the link they joined through, who they brought without naming them, and their rewards. */
final class ReferralPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'referrals' => [
                'code' => ReferralCode::query()->where('user_id', $user->id)->value('code'),
                'joined_through_a_link' => Referral::query()->where('referred_id', $user->id)->get()->map(fn (Referral $referral): array => $referral->only(['created_at', 'source']))->all(),
                'made' => Referral::query()->where('referrer_id', $user->id)->get()->map(fn (Referral $referral): array => $referral->only(['status', 'created_at']))->all(),
                'rewards' => ReferralReward::query()->where('user_id', $user->id)->get()->map(fn (ReferralReward $reward): array => $reward->only(['reward', 'status', 'credits', 'days', 'amount_cents', 'created_at']))->all(),
            ],
        ];
    }
}
