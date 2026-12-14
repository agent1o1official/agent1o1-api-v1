<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\EconomicsDetail;
use Illuminate\Http\JsonResponse;

/** Show AI cost by product feature. */
final readonly class FeatureEconomicsController
{
    public function __construct(private EconomicsDetail $economics) {}

    /** Show it, for the last month by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->economics->features(max(1, min($request->integer('days', 30), 365))));
    }
}
