<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralVisitDay;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Show how referrals do across every programme: who joined, how many went on to use and pay, what was given, and who brought the most. */
final readonly class ReferralStatsController
{
    private const int TOP = 10;

    /** Show them, over the last given days. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:3650']]);
        $days = $request->integer('days', 30);
        $since = now()->subDays($days);
        $referrals = Referral::query()->where('created_at', '>=', $since)->get(['status', 'activated_at', 'converted_at']);
        $joined = $referrals->where('status', '!=', ReferralStatus::Rejected);
        $signups = $joined->count();
        $granted = ReferralReward::query()->where('status', ReferralRewardStatus::Granted)->where('granted_at', '>=', $since)->get(['reward', 'credits', 'days', 'amount_cents']);
        $top = Referral::query()->where('status', ReferralStatus::Converted)->where('converted_at', '>=', $since)
            ->selectRaw('referrer_id, count(*) as converted')->groupBy('referrer_id')->orderByDesc('converted')->limit(self::TOP)->get();
        $visits = ReferralVisitDay::query()->where('day', '>=', $since->toDateString())->selectRaw('day, sum(visits) as total')->groupBy('day')->orderBy('day')->get()
            ->map(fn (ReferralVisitDay $row): array => ['day' => $row->day->toDateString(), 'visits' => Cast::int($row->getAttribute('total'))]);
        $people = User::query()->whereIn('id', $top->pluck('referrer_id'))->get(['id', 'name', 'email'])->keyBy('id');

        return ApiResponse::success([
            'window_days' => $days,
            'visits' => $visits->sum('visits'),
            'visits_by_day' => $visits->all(),
            'visits_all_time' => Cast::int(ReferralCode::query()->sum('visits')),
            'signups' => $signups,
            'rejected' => $referrals->count() - $signups,
            'by_status' => $referrals->countBy(fn (Referral $referral): string => $referral->status->value)->all(),
            'activation_rate' => $signups === 0 ? 0 : round($joined->whereNotNull('activated_at')->count() / $signups, 4),
            'conversion_rate' => $signups === 0 ? 0 : round($joined->where('status', ReferralStatus::Converted)->count() / $signups, 4),
            'credits_given' => Cast::int($granted->where('reward', ReferralRewardType::Credits)->sum('credits')),
            'plan_days_given' => Cast::int($granted->whereIn('reward', [ReferralRewardType::PlanTime, ReferralRewardType::TrialDays])->sum('days')),
            'invoice_credit_cents_given' => Cast::int($granted->where('reward', ReferralRewardType::InvoiceCredit)->sum('amount_cents')),
            'rewards_revoked' => ReferralReward::query()->where('revoked_at', '>=', $since)->count(),
            'rewards_awaiting_approval' => ReferralReward::query()->where('status', ReferralRewardStatus::AwaitingApproval)->count(),
            'top_referrers' => $top->map(function (Referral $row) use ($people): array {
                $id = Cast::string($row->getAttribute('referrer_id'));

                return ['user_id' => $id, 'name' => $people->get($id)?->name, 'email' => $people->get($id)?->email, 'converted' => Cast::int($row->getAttribute('converted'))];
            })->all(),
        ]);
    }
}
