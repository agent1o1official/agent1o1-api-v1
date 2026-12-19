<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\ReferralProgramRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List referral programmes with how they are doing, show one, and make, change and delete them. */
final readonly class ReferralProgramController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest first. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['live' => ReferralProgram::live()?->id, 'programs' => ReferralProgram::query()->with('rules.plan')->latest()->get()->map($this->present(...))->all()]);
    }

    /** Show one with its rules in order and its results. */
    public function show(ReferralProgram $program): JsonResponse
    {
        return ApiResponse::success($this->present($program->load(['rules' => fn (HasMany $query): HasMany => $query->orderBy('sort_order'), 'rules.plan'])));
    }

    /** Make one. */
    public function store(ReferralProgramRequest $request): JsonResponse
    {
        $program = ReferralProgram::query()->create($request->fields());
        $this->audit->record($request->admin(), 'referrals.program.created', $program, null, $program->only(['name', 'is_active', 'hold_days']));

        return ApiResponse::created($this->present($program->refresh()));
    }

    /** Change one. */
    public function update(ReferralProgramRequest $request, ReferralProgram $program): JsonResponse
    {
        $original = $program->getAttributes();
        $program->update($request->fields());
        $this->audit->recordChanges($request->admin(), 'referrals.program.updated', $program, $original);

        return ApiResponse::success($this->present($program));
    }

    /**
     * Delete one nobody joined through; switch the others off instead.
     *
     * @throws AdminRefused
     */
    public function destroy(ReasonRequest $request, ReferralProgram $program): Response
    {
        if (Referral::query()->where('program_id', $program->id)->exists()) {
            throw new AdminRefused('People joined through this programme. Switch it off instead.', 409);
        }

        $this->audit->record($request->admin(), 'referrals.program.deleted', $program, $program->only(['name']), null, $request->reason());
        $program->delete();

        return ApiResponse::noContent();
    }

    /**
     * Show a programme with its rules and results.
     *
     * @return array<string, mixed>
     */
    private function present(ReferralProgram $program): array
    {
        $referrals = Referral::query()->where('program_id', $program->id);

        return [...$program->loadMissing('rules.plan')->toArray(), 'results' => [
            'joined' => (clone $referrals)->count(),
            'paying' => (clone $referrals)->where('status', ReferralStatus::Converted)->count(),
            'rejected' => (clone $referrals)->where('status', ReferralStatus::Rejected)->count(),
            'credits_given' => (int) ReferralReward::query()->whereIn('referral_id', (clone $referrals)->select('id'))->where('status', ReferralRewardStatus::Granted)->whereNotNull('credit_grant_id')->sum('credits'),
        ]];
    }
}
