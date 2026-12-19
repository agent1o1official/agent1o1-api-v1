<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Pricing\BillingPolicies;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Show and change the free credit, trial, abuse and spend guard rules. */
final readonly class CreditPolicyController
{
    public function __construct(private BillingPolicies $policies) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->policies->creditPolicies());
    }

    /** Change them; credits already granted are untouched. */
    public function update(ReasonRequest $request): JsonResponse
    {
        $request->validate([
            'free_credits' => ['sometimes', 'array:one_per_owner,require_verified_email'], 'free_credits.*' => ['boolean'],
            'trials' => ['sometimes', 'array:one_per_user,one_per_card,block_prepaid_cards'], 'trials.*' => ['boolean'],
            'abuse' => ['sometimes', 'array:block_disposable_email,max_free_claims_per_network_per_day'], 'abuse.block_disposable_email' => ['boolean'], 'abuse.max_free_claims_per_network_per_day' => ['integer', 'min:0', 'max:1000'],
            'guardrails' => ['sometimes', 'array:free_tier_daily_budget_usd,platform_daily_budget_usd,platform_hard_stop_ratio'], 'guardrails.*_usd' => ['numeric', 'min:0'], 'guardrails.platform_hard_stop_ratio' => ['numeric', 'min:1', 'max:10'],
        ]);

        foreach (['free_credits', 'trials', 'abuse', 'guardrails'] as $group) {
            if ($request->has($group)) {
                $this->policies->update($request->admin(), "billing.{$group}.", Cast::array($request->input($group)), 'pricing.credit_policies.updated', $request->reason());
            }
        }

        return ApiResponse::success($this->policies->creditPolicies());
    }
}
