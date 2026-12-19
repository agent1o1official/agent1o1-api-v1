<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\GrowthMetrics;
use Illuminate\Http\JsonResponse;

/** Show daily, weekly and monthly active people. */
final readonly class ActiveUserController
{
    public function __construct(private GrowthMetrics $metrics) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->metrics->activeUsers());
    }
}
