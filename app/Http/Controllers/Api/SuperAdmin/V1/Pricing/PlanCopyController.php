<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanCatalog;
use Illuminate\Http\JsonResponse;

/** Copy a plan as a starting point. */
final readonly class PlanCopyController
{
    public function __construct(private PlanCatalog $plans) {}

    /** Copy it. */
    public function store(AdminRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::created($this->plans->duplicate($request->admin(), $plan)->toArray(), 'Plan copied.');
    }
}
