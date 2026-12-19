<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Switch a referral rule on or off. */
final readonly class ReferralRuleToggleController
{
    public function __construct(private AdminAudit $audit) {}

    /** Flip it. */
    public function store(AdminRequest $request, ReferralRule $rule): JsonResponse
    {
        $rule->update(['is_active' => ! $rule->getAttribute('is_active')]);
        $this->audit->record($request->admin(), 'referrals.rule.toggled', $rule, null, ['is_active' => $rule->getAttribute('is_active')]);

        return ApiResponse::success($rule->toArray());
    }
}
