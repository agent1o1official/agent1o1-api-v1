<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueInsights;
use Illuminate\Http\JsonResponse;

/** Show monthly paying cohorts and how many still pay. */
final readonly class CohortController
{
    public function __construct(private RevenueInsights $insights) {}

    /** Show them, a year by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->insights->cohorts(max(1, min($request->integer('months', 12), 24))));
    }
}
