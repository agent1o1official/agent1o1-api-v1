<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Operations\ModelUsageReport;
use Illuminate\Http\JsonResponse;

/**
 * The read-only views of the model setup: what is wrong, what is connected,
 * what workspaces bring, what is used and what it earns.
 */
class SuperAdminModelInsightUsageController
{
    public function index(AdminRequest $request, ModelUsageReport $report): JsonResponse
    {
        $request->validate([
            'days' => ['nullable', 'integer', 'between:1,'.ModelUsageReport::MAX_DAYS],
            'workspace_id' => ['nullable', 'uuid'],
        ]);

        return ApiResponse::success($report->report($request->integer('days', 7), $request->filled('workspace_id') ? $request->string('workspace_id')->toString() : null));
    }
}
