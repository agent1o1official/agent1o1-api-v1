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
class SuperAdminModelInsightTopSpendersController
{
    /**
     * The workspaces that cost you the most.
     */
    public function index(AdminRequest $request, ModelUsageReport $report): JsonResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'between:1,'.ModelUsageReport::MAX_DAYS]]);

        return ApiResponse::success($report->topWorkspaces($request->integer('days', 7)));
    }
}
