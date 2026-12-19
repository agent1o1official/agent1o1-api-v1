<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\UnitEconomics;
use Illuminate\Http\JsonResponse;

/** Show revenue against AI cost per plan. */
final readonly class PlanEconomicsController
{
    public function __construct(private UnitEconomics $economics) {}

    /** List them. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->economics->plans(max(1, min($request->integer('days', 30), 365))));
    }
}
