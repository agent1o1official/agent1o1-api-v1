<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Enums\Billing\ReferralStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Referral;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List who joined through links, show one, rule one out, or overrule a rejection. */
final readonly class ReferralReviewController
{
    public function __construct(private Referrals $referrals, private AdminAudit $audit) {}

    /** List them, newest first, by status when asked. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = Referral::query()->with(['referrer:id,name,email', 'referred:id,name,email', 'rewards'])
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->latest()->paginate($request->perPage(50));

        return ApiResponse::success(['data' => $page->items(), 'total' => $page->total()]);
    }

    /** Show one, with both people, its programme and what it earned. */
    public function show(Referral $referral): JsonResponse
    {
        return ApiResponse::success($referral->load(['referrer:id,name,email', 'referred:id,name,email', 'program:id,name', 'rewards'])->toArray());
    }

    /** Rule one out, taking back what it earned. */
    public function destroy(ReasonRequest $request, Referral $referral): JsonResponse
    {
        $this->referrals->reject($referral, $request->reason());
        $this->audit->record($request->admin(), 'referrals.rejected', $referral, reason: $request->reason());

        return ApiResponse::success($referral->refresh()->toArray(), 'Referral rejected.');
    }

    /**
     * Put a rejected one back.
     *
     * @throws AdminRefused
     */
    public function update(ReasonRequest $request, Referral $referral): JsonResponse
    {
        if ($referral->status !== ReferralStatus::Rejected) {
            throw new AdminRefused('Only a rejected referral can be put back.', 409);
        }

        $this->referrals->restore($referral);
        $this->audit->record($request->admin(), 'referrals.restored', $referral, reason: $request->reason());

        return ApiResponse::success($referral->refresh()->toArray(), 'Referral put back.');
    }
}
