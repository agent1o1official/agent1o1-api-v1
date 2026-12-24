<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueInsights;
use Illuminate\Http\JsonResponse;

/** Show sign-ups by sign-in method, and how many ran something and paid. */
final readonly class AcquisitionController
{
    public function __construct(private RevenueInsights $insights) {}

    /** Show it, for the last month by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->insights->acquisition(max(1, min($request->integer('days', 30), 365))));
    }
}
