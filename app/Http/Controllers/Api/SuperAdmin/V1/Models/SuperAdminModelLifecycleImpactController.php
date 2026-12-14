<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelLifecycleImpactController
{
    public function __construct(private readonly SuperAdminModelLifecycleService $lifecycle) {}

    /**
     * What retiring the model would move, so the screen can say so first.
     */
    public function index(AdminRequest $request, ModelCatalog $model): JsonResponse
    {
        return ApiResponse::success($this->lifecycle->usage($model));
    }
}
