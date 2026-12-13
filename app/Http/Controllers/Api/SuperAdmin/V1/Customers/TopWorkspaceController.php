<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Customers\PlatformStats;
use Illuminate\Http\JsonResponse;

/** Show the workspaces that used the most credits lately. */
final readonly class TopWorkspaceController
{
    public function __construct(private PlatformStats $stats) {}

    /** List them. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->stats->topWorkspaces(max(1, min($request->integer('days', 30), 365)), max(1, min($request->integer('limit', 10), 50))));
    }
}
