<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\UnitEconomics;
use Illuminate\Http\JsonResponse;

/** Show whether customers pay for their AI use. */
final readonly class EconomicsController
{
    public function __construct(private UnitEconomics $economics) {}

    /** Show the totals. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->economics->overview(max(1, min($request->integer('days', 30), 365))));
    }
}
