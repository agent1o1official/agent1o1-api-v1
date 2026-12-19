<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Catalog\AppEditor;
use Illuminate\Http\JsonResponse;

/** Undo one change to an app. */
final readonly class AppRevertController
{
    public function __construct(private AppEditor $apps) {}

    /** Undo it. */
    public function store(ReasonRequest $request, NodeCategory $category, SuperAdminAuditLog $log): JsonResponse
    {
        return ApiResponse::success($this->apps->revert($request->admin(), $category, $log, $request->reason())->toArray(), 'Change undone.');
    }
}
