<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Intelligence\EconomicsDetail;
use Illuminate\Http\JsonResponse;

/** Show one customer's economics in detail. */
final readonly class CustomerEconomicsDetailController
{
    public function __construct(private EconomicsDetail $economics) {}

    /** Show it, for the last month by default. */
    public function show(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success($this->economics->customer($workspace, max(1, min($request->integer('days', 30), 365))));
    }
}
