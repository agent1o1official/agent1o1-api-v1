<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueInsights;
use Illuminate\Http\JsonResponse;

/** Show lifetime value by plan. */
final readonly class LifetimeValueController
{
    public function __construct(private RevenueInsights $insights) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->insights->lifetimeValue());
    }
}
