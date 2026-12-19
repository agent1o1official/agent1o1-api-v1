<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Enums\Billing\PaymentGateway;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanPrices;
use Illuminate\Http\JsonResponse;

/** Make the gateway prices a plan lacks. */
final readonly class PlanSyncController
{
    public function __construct(private PlanPrices $prices) {}

    /** Make them at one gateway. */
    public function store(StepUpRequest $request, Plan $plan, string $gateway): JsonResponse
    {
        return ApiResponse::success(['created' => $this->prices->sync($request->admin(), $plan, PaymentGateway::from($gateway), $request->reason())], 'Gateway prices in step.');
    }
}
