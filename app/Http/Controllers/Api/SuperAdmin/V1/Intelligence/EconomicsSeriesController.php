<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\EconomicsDetail;
use Illuminate\Http\JsonResponse;

/** Show revenue, AI cost and margin day by day. */
final readonly class EconomicsSeriesController
{
    public function __construct(private EconomicsDetail $economics) {}

    /** Show it, for the last month by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->economics->timeseries(min(90, max(1, min($request->integer('days', 30), 365)))));
    }
}
