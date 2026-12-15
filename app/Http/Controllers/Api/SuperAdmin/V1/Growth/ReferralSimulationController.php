<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Enums\Billing\ReferralTrigger;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Services\Billing\Referrals\ReferralSimulator;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Try a referral programme without anyone joining. */
final readonly class ReferralSimulationController
{
    public function __construct(private ReferralSimulator $simulator) {}

    /** Show what each of its rules would give for a step, and when. */
    public function store(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        $request->validate(['trigger' => ['required', Rule::enum(ReferralTrigger::class)->except(ReferralTrigger::Manual)], 'paying_referrals' => ['sometimes', 'integer', 'min:0', 'max:100000'], 'credits_this_month' => ['sometimes', 'integer', 'min:0']]);

        return ApiResponse::success(['results' => $this->simulator->simulate($program, ReferralTrigger::from($request->string('trigger')->toString()), $request->integer('paying_referrals', 1), $request->integer('credits_this_month'))]);
    }
}
