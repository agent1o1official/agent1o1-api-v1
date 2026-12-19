<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\GrowthMetrics;
use Illuminate\Http\JsonResponse;

/** Show weekly signup cohorts and how many stayed. */
final readonly class RetentionController
{
    public function __construct(private GrowthMetrics $metrics) {}

    /** Show it. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->metrics->retention(max(1, min($request->integer('weeks', 8), 26))));
    }
}
