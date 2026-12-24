<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralStatus;
use App\Models\Auth\User;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralVisitDay;
use App\Services\Integrations\Nodes\Cast;

/** How referrals do across every programme: who joined, how many went on to use and pay, what was given, and who brought the most. */
final readonly class ReferralStats
{
    private const int TOP = 10;

    /**
     * Get them over the last given days.
     *
     * @return array{window_days: int, visits: int, visits_by_day: array<int, array{day: string, visits: int}>, visits_all_time: int, signups: int, rejected: int, by_status: array<array-key, int>, activation_rate: float, conversion_rate: float, credits_given: int, plan_days_given: int, invoice_credit_cents_given: int, rewards_revoked: int, rewards_awaiting_approval: int, top_referrers: array<int, array{user_id: string, name: ?string, email: ?string, converted: int}>}
     */
    public function get(int $days): array
    {
        $since = now()->subDays($days);
        $referrals = Referral::query()->where('created_at', '>=', $since)->get(['status', 'activated_at', 'converted_at']);
        $joined = $referrals->where('status', '!=', ReferralStatus::Rejected);
        $signups = $joined->count();
        $granted = ReferralReward::query()->where('status', ReferralRewardStatus::Granted)->where('granted_at', '>=', $since)->get(['reward', 'credits', 'days', 'amount_cents', 'credit_grant_id', 'plan_grant_id', 'balance_transaction_id']);
        $top = Referral::query()->where('status', ReferralStatus::Converted)->where('converted_at', '>=', $since)
            ->selectRaw('referrer_id, count(*) as converted')->groupBy('referrer_id')->orderByDesc('converted')->limit(self::TOP)->get();
        $visits = ReferralVisitDay::query()->where('day', '>=', $since->toDateString())->selectRaw('day, sum(visits) as total')->groupBy('day')->orderBy('day')->get()
            ->map(fn (ReferralVisitDay $row): array => ['day' => $row->day->toDateString(), 'visits' => Cast::int($row->getAttribute('total'))]);
        $people = User::query()->whereIn('id', $top->pluck('referrer_id'))->get(['id', 'name', 'email'])->keyBy('id');

        return [
            'window_days' => $days,
            'visits' => Cast::int($visits->sum('visits')),
            'visits_by_day' => $visits->all(),
            'visits_all_time' => Cast::int(ReferralCode::query()->sum('visits')),
            'signups' => $signups,
            'rejected' => $referrals->count() - $signups,
            'by_status' => $referrals->countBy(fn (Referral $referral): string => $referral->status->value)->all(),
            'activation_rate' => $signups === 0 ? 0 : round($joined->whereNotNull('activated_at')->count() / $signups, 4),
            'conversion_rate' => $signups === 0 ? 0 : round($joined->where('status', ReferralStatus::Converted)->count() / $signups, 4),
            'credits_given' => Cast::int($granted->whereNotNull('credit_grant_id')->sum('credits')),
            'plan_days_given' => Cast::int($granted->filter(fn (ReferralReward $reward): bool => $reward->plan_grant_id !== null || $reward->reward === ReferralRewardType::TrialDays)->sum('days')),
            'invoice_credit_cents_given' => Cast::int($granted->whereNotNull('balance_transaction_id')->sum('amount_cents')),
            'rewards_revoked' => ReferralReward::query()->where('revoked_at', '>=', $since)->count(),
            'rewards_awaiting_approval' => ReferralReward::query()->where('status', ReferralRewardStatus::AwaitingApproval)->count(),
            'top_referrers' => $top->map(function (Referral $row) use ($people): array {
                $id = Cast::string($row->getAttribute('referrer_id'));

                return ['user_id' => $id, 'name' => $people->get($id)?->name, 'email' => $people->get($id)?->email, 'converted' => Cast::int($row->getAttribute('converted'))];
            })->all(),
        ];
    }
}
