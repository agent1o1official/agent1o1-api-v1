<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanImpact;
use Illuminate\Http\JsonResponse;

/** Preview what a plan change would do to its customers. */
final readonly class PlanPreviewController
{
    public function __construct(private PlanImpact $impact) {}

    /** Preview it. */
    public function store(AdminRequest $request, Plan $plan): JsonResponse
    {
        /** @var array<string, mixed> $proposed */
        $proposed = $request->validate(['credits_monthly' => ['sometimes', 'integer', 'min:0'], 'limits' => ['sometimes', 'array'], 'features' => ['sometimes', 'array'], 'prices' => ['sometimes', 'array']]);

        return ApiResponse::success($this->impact->preview($plan, $proposed));
    }
}
