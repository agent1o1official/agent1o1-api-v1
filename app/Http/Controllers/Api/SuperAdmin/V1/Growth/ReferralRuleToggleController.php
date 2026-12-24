<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Http\JsonResponse;

/** Switch a referral rule on or off. */
final readonly class ReferralRuleToggleController
{
    public function __construct(private ReferralAdmin $admin) {}

    /** Flip it. */
    public function store(AdminRequest $request, ReferralRule $rule): JsonResponse
    {
        $this->admin->toggleRule($request->admin(), $rule);

        return ApiResponse::success($rule->toArray());
    }
}
