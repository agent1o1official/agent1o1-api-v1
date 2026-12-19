<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Make a referral programme the default, offered when no other is live. */
final readonly class ReferralProgramDefaultController
{
    public function __construct(private AdminAudit $audit) {}

    /** Make it the default; the one that was stops being it. */
    public function store(ReasonRequest $request, ReferralProgram $program): JsonResponse
    {
        $previous = ReferralProgram::query()->where('is_default', true)->value('id');
        $program->update(['is_default' => true]);
        $this->audit->record($request->admin(), 'referrals.program.made_default', $program, ['default' => $previous], ['default' => $program->id], $request->reason());

        return ApiResponse::success($program->refresh()->toArray(), 'Default programme changed.');
    }
}
