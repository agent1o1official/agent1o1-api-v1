<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanCatalog;
use Illuminate\Http\JsonResponse;

/** Put a plan on sale or take it off. */
final readonly class PlanActivationController
{
    public function __construct(private PlanCatalog $plans) {}

    /** Put it on sale. */
    public function store(ReasonRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->plans->setActive($request->admin(), $plan, true, $request->reason())->toArray(), 'Plan on sale.');
    }

    /** Take it off sale. */
    public function destroy(ReasonRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->plans->setActive($request->admin(), $plan, false, $request->reason())->toArray(), 'Plan off sale.');
    }
}
