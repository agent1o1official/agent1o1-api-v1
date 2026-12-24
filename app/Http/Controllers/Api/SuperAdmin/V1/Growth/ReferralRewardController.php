<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ManualReferralRewardRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralReward;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List referral rewards, give one by hand, approve one that waits, or take one back. */
final readonly class ReferralRewardController
{
    public function __construct(private ReferralAdmin $admin) {}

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
        $workspaceId = $request->filled('workspace_id') ? $request->string('workspace_id')->toString() : null;
        $reward = $this->admin->giveReward($request->admin(), $request->string('user_id')->toString(), $workspaceId, $request->rewardType(), $request->rewardValues(), $request->reason());

        return ApiResponse::created($reward->toArray());
    }

    /**
     * Approve one that waits and give it now, or give a held one early.
     *
     * @throws AdminRefused
     */
    public function update(StepUpRequest $request, ReferralReward $reward): JsonResponse
    {
        $given = $this->admin->approveReward($request->admin(), $reward, $request->reason());

        return ApiResponse::success($reward->refresh()->toArray(), $given ? 'Reward given.' : 'Approved, but it can\'t be given yet. It is tried again every ten minutes.');
    }

    /** Take one back. */
    public function destroy(ReasonRequest $request, ReferralReward $reward): JsonResponse
    {
        $this->admin->revokeReward($request->admin(), $reward, $request->reason());

        return ApiResponse::success($reward->refresh()->toArray(), 'Reward taken back.');
    }
}
