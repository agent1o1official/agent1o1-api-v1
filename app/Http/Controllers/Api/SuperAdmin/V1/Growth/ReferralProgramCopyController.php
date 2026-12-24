<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Http\JsonResponse;

/** Copy a referral programme with its rules, switched off, to change and start later. */
final readonly class ReferralProgramCopyController
{
    public function __construct(private ReferralAdmin $admin) {}

    /** Copy it. */
    public function store(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        return ApiResponse::created($this->admin->copyProgram($request->admin(), $program)->load('rules.plan')->toArray());
    }
}
