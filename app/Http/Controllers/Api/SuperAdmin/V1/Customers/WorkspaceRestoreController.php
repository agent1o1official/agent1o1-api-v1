<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\CustomerWorkspaceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Customers\WorkspaceModeration;
use Illuminate\Http\JsonResponse;

/** Restore a suspended workspace. */
final readonly class WorkspaceRestoreController
{
    public function __construct(private WorkspaceModeration $workspaces) {}

    /** Do it. */
    public function store(ReasonRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success(CustomerWorkspaceResource::make($this->workspaces->unsuspend($request->admin(), $workspace, $request->reason()))->resolve($request), 'Workspace restored.');
    }
}
