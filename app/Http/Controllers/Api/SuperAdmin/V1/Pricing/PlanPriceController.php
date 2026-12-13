<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\PlanPricesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanPrices;
use Illuminate\Http\JsonResponse;

/** Change what a plan costs new buyers. */
final readonly class PlanPriceController
{
    public function __construct(private PlanPrices $prices) {}

    /** Change it. */
    public function update(PlanPricesRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->prices->change($request->admin(), $plan, $request->amounts(), $request->reason())->toArray(), 'Prices changed for new buyers; existing subscribers keep theirs.');
    }
}
