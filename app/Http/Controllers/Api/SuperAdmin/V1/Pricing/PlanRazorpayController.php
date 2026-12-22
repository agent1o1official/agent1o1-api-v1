<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanPrices;
use Illuminate\Http\JsonResponse;

/** Link a plan to Razorpay plans made in the Razorpay dashboard. */
final readonly class PlanRazorpayController
{
    public function __construct(private PlanPrices $prices) {}

    /** Link it. */
    public function update(ReasonRequest $request, Plan $plan): JsonResponse
    {
        /** @var array<string, ?string> $ids */
        $ids = $request->validate(['razorpay_plan_id_monthly' => ['sometimes', 'nullable', 'string', 'starts_with:plan_', 'max:60'], 'razorpay_plan_id_quarterly' => ['sometimes', 'nullable', 'string', 'starts_with:plan_', 'max:60'], 'razorpay_plan_id_yearly' => ['sometimes', 'nullable', 'string', 'starts_with:plan_', 'max:60']]);
        $plan = $this->prices->linkRazorpay($request->admin(), $plan, $ids, $request->reason());

        return ApiResponse::success($plan->only(['id', 'razorpay_plan_id_monthly', 'razorpay_plan_id_quarterly', 'razorpay_plan_id_yearly']));
    }
}
