<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Operations\ModelMargins;
use Illuminate\Http\JsonResponse;

/**
 * The read-only views of the model setup: what is wrong, what is connected,
 * what workspaces bring, what is used and what it earns.
 */
class SuperAdminModelInsightMarginsController
{
    public function index(AdminRequest $request, ModelMargins $margins): JsonResponse
    {
        $request->validate(['lifetime_months' => ['nullable', 'integer', 'between:6,120']]);

        return ApiResponse::success($margins->report($request->integer('lifetime_months', 36)));
    }
}
