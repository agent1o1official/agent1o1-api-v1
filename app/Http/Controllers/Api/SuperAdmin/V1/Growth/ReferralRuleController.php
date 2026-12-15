<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReferralRuleRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Add, change and remove what a referral programme rewards; rewards already earned keep their values. */
final readonly class ReferralRuleController
{
    public function __construct(private AdminAudit $audit) {}

    /** Add one. */
    public function store(ReferralRuleRequest $request, ReferralProgram $program): JsonResponse
    {
        $rule = $program->rules()->create($request->fields());
        $this->audit->record($request->admin(), 'referrals.rule.created', $rule, null, $rule->only(['name', 'trigger', 'recipient', 'reward', 'credits', 'days']));

        return ApiResponse::created($rule->refresh()->toArray());
    }

    /** Change one. */
    public function update(ReferralRuleRequest $request, ReferralRule $rule): JsonResponse
    {
        $original = $rule->getAttributes();
        $rule->update($request->fields());
        $this->audit->recordChanges($request->admin(), 'referrals.rule.updated', $rule, $original);

        return ApiResponse::success($rule->toArray());
    }

    /** Remove one. */
    public function destroy(AdminRequest $request, ReferralRule $rule): Response
    {
        $this->audit->record($request->admin(), 'referrals.rule.deleted', $rule, $rule->only(['name', 'trigger', 'reward']));
        $rule->delete();

        return ApiResponse::noContent();
    }
}
