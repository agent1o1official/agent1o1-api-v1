<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralTrigger;
use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ManualReferralRewardRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralReward;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Referrals\ReferralRewards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** List referral rewards, give one by hand, approve one that waits, or take one back. */
final readonly class ReferralRewardController
{
    public function __construct(private ReferralRewards $rewards, private AdminAudit $audit) {}

    /** List them, newest first, by status when asked. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = ReferralReward::query()->with(['user:id,name,email', 'plan:id,name'])
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->latest()->paginate($request->perPage(50));

        return ApiResponse::success(['data' => $page->items(), 'total' => $page->total()]);
    }

    /** Give someone a reward by hand: credits, plan time, money off an invoice or trial days, in a workspace they belong to when one is chosen. */
    public function store(ManualReferralRewardRequest $request): JsonResponse
    {
        $reward = ReferralReward::query()->create([
            ...$request->rewardValues(),
            'user_id' => $request->string('user_id')->toString(),
            'workspace_id' => $request->filled('workspace_id') ? $request->string('workspace_id')->toString() : null,
            'trigger' => ReferralTrigger::Manual,
            'reward' => $request->rewardType(),
            'status' => ReferralRewardStatus::Held,
            'grant_after' => now(),
            'reason' => $request->reason(),
            'idempotency_key' => 'manual:'.Str::uuid7(),
        ]);
        $this->audit->record($request->admin(), 'referrals.reward.given', $reward, null, $reward->only(['user_id', 'workspace_id', 'reward', 'credits', 'plan_id', 'days', 'amount_cents']), $request->reason());
        $this->rewards->grant($reward);

        return ApiResponse::created($reward->refresh()->toArray());
    }

    /**
     * Approve one that waits and give it now, or give a held one early.
     *
     * @throws AdminRefused
     */
    public function update(StepUpRequest $request, ReferralReward $reward): JsonResponse
    {
        if (! in_array($reward->status, [ReferralRewardStatus::AwaitingApproval, ReferralRewardStatus::Held], true)) {
            throw new AdminRefused('This reward was already given or taken back.', 409);
        }

        $reward->update(['status' => ReferralRewardStatus::Held, 'grant_after' => now()]);
        $this->audit->record($request->admin(), 'referrals.reward.approved', $reward, reason: $request->reason());
        $given = $this->rewards->grant($reward);

        return ApiResponse::success($reward->refresh()->toArray(), $given ? 'Reward given.' : 'Approved, but it can\'t be given yet. It is tried again every ten minutes.');
    }

    /** Take one back. */
    public function destroy(ReasonRequest $request, ReferralReward $reward): JsonResponse
    {
        $this->rewards->revoke($reward, $request->reason());
        $this->audit->record($request->admin(), 'referrals.reward.revoked', $reward, reason: $request->reason());

        return ApiResponse::success($reward->refresh()->toArray(), 'Reward taken back.');
    }
}
