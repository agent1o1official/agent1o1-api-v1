<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanCatalog;
use Illuminate\Http\JsonResponse;

/** Archive a plan or bring it back. */
final readonly class PlanArchiveController
{
    public function __construct(private PlanCatalog $plans) {}

    /** Archive it. */
    public function store(ReasonRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->plans->setArchived($request->admin(), $plan, true, $request->reason())->toArray(), 'Plan archived.');
    }

    /** Bring it back, still off sale. */
    public function destroy(ReasonRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->plans->setArchived($request->admin(), $plan, false, $request->reason())->toArray(), 'Plan restored.');
    }
}
