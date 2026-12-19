<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueMetrics;
use Illuminate\Http\JsonResponse;

/** Show revenue per plan. */
final readonly class RevenuePlanController
{
    public function __construct(private RevenueMetrics $metrics) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->metrics->plans());
    }
}
