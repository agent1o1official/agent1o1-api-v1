<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReferralRuleRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Add, change and remove what a referral programme rewards; rewards already earned keep their values. */
final readonly class ReferralRuleController
{
    public function __construct(private ReferralAdmin $admin) {}

    /** Add one. */
    public function store(ReferralRuleRequest $request, ReferralProgram $program): JsonResponse
    {
        return ApiResponse::created($this->admin->createRule($request->admin(), $program, $request->fields())->toArray());
    }

    /** Change one. */
    public function update(ReferralRuleRequest $request, ReferralRule $rule): JsonResponse
    {
        $this->admin->updateRule($request->admin(), $rule, $request->fields());

        return ApiResponse::success($rule->toArray());
    }

    /** Remove one. */
    public function destroy(AdminRequest $request, ReferralRule $rule): Response
    {
        $this->admin->deleteRule($request->admin(), $rule);

        return ApiResponse::noContent();
    }
}
