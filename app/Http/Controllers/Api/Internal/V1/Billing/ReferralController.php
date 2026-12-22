<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralStatus;
use App\Exceptions\Billing\ReferralRefused;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Show a member their link, what it earns and who joined with it, and let them change its words and where rewards go. */
final readonly class ReferralController
{
    private const int PER_PAGE = 25;

    private const int MAX_PER_PAGE = 100;

    public function __construct(private ReferralCodes $codes) {}

    /** Show it all, a page of people and rewards at a time; people who joined are shown by first name only. */
    public function show(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE]]);
        $page = $request->integer('page', 1);
        $perPage = $request->integer('per_page', self::PER_PAGE);
        $code = $this->codes->for($user);
        $program = $this->codes->programFor($code);
        $referrals = Referral::query()->with('referred')->where('referrer_id', $user->id)->where('status', '!=', ReferralStatus::Rejected);
        $rewards = ReferralReward::query()->where('user_id', $user->id);

        $rewardWorkspace = $this->codes->rewardWorkspace($user);
        $planTime = $rewardWorkspace instanceof Workspace ? $this->planTime($rewardWorkspace) : null;

        return ApiResponse::success([
            'enabled' => $program instanceof ReferralProgram,
            'can_customize_code' => ($program->allow_custom_codes ?? false) && $code->custom_code_set_at === null,
            'code' => $code->code,
            'link' => $this->codes->link($code),
            'reward_workspace_id' => $rewardWorkspace?->id,
            'program' => $program instanceof ReferralProgram ? [
                'name' => $program->name,
                'description' => $program->getAttribute('description'),
                'hold_days' => $program->hold_days,
                'ends_at' => $program->ends_at,
                'rules' => $program->rules()->with('plan')->where('is_active', true)->orderBy('sort_order')->get()->map(fn (ReferralRule $rule): array => [...$rule->only(['name', 'trigger', 'recipient', 'reward', 'credits', 'days', 'amount_cents', 'milestone']), 'plan' => $rule->plan?->name])->all(),
            ] : null,
            'totals' => [
                'visits' => $code->visits,
                'joined' => (clone $referrals)->count(),
                'paying' => (clone $referrals)->where('status', ReferralStatus::Converted)->count(),
                'credits_earned' => (int) (clone $rewards)->where('status', ReferralRewardStatus::Granted)->whereNotNull('credit_grant_id')->sum('credits'),
                'credits_coming' => (int) (clone $rewards)->whereIn('status', [ReferralRewardStatus::Held, ReferralRewardStatus::AwaitingApproval])->where('reward', ReferralRewardType::Credits)->sum('credits'),
                'plan_days_earned' => (int) (clone $rewards)->where('status', ReferralRewardStatus::Granted)->whereNotNull('plan_grant_id')->sum('days'),
                'invoice_credit_cents' => (int) (clone $rewards)->where('status', ReferralRewardStatus::Granted)->whereNotNull('balance_transaction_id')->sum('amount_cents'),
            ],
            'free_plan_time' => $planTime instanceof PlanGrant ? ['plan' => $planTime->plan?->name, 'expires_at' => $planTime->expires_at] : null,
            'pages' => [
                'page' => $page,
                'per_page' => $perPage,
                'referrals_total' => $joined = (clone $referrals)->count(),
                'rewards_total' => $earned = (clone $rewards)->count(),
                'has_more' => $page * $perPage < max($joined, $earned),
            ],
            'referrals' => $referrals->latest()->latest('id')->forPage($page, $perPage)->get()->map(fn (Referral $referral): array => ['id' => $referral->id, 'name' => Str::before(trim($referral->referred->name), ' '), 'status' => $referral->status->value, 'joined_at' => $referral->created_at])->all(),
            'rewards' => $rewards->with('plan')->latest()->latest('id')->forPage($page, $perPage)->get()->map(fn (ReferralReward $reward): array => [...$reward->only(['id', 'trigger', 'reward', 'credits', 'days', 'amount_cents', 'status', 'grant_after', 'granted_at']), 'plan' => $reward->plan?->name])->all(),
        ]);
    }

    /**
     * Change the link's words, or the workspace rewards go to.
     *
     * @throws ReferralRefused
     */
    public function update(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate([
            'code' => ['sometimes', 'string', 'regex:'.ReferralCodes::PATTERN],
            'reward_workspace_id' => ['sometimes', 'nullable', 'uuid', Rule::exists((new Workspace)->getTable(), 'id')->where('owner_id', $user->id)],
        ]);
        $code = $this->codes->for($user);

        if ($request->filled('code')) {
            if ($this->codes->programFor($code)?->allow_custom_codes !== true) {
                throw new ReferralRefused('Choosing your own link isn\'t open right now.');
            }

            $this->codes->rename($code, $request->string('code')->toString(), byMember: true);
        }

        if ($request->has('reward_workspace_id')) {
            $code->update(['reward_workspace_id' => $request->input('reward_workspace_id')]);
        }

        return $this->show($request, $user);
    }

    /** Get the plan time rewards are giving the workspace now, the one that lasts longest. */
    private function planTime(Workspace $workspace): ?PlanGrant
    {
        return PlanGrant::query()->active()->with('plan')->where('workspace_id', $workspace->id)->where('source', PlanGrantSource::Referral)->latest('expires_at')->first();
    }
}
