<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\GrowthMetrics;
use Illuminate\Http\JsonResponse;

/** Show paying workspaces that went quiet. */
final readonly class AtRiskController
{
    public function __construct(private GrowthMetrics $metrics) {}

    /** Show it. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->metrics->atRisk(max(1, min($request->integer('quiet_days', 14), 90)), max(1, min($request->integer('limit', 50), 200))));
    }
}
