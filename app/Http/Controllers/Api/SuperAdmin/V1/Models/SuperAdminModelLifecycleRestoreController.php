<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\ModelChangeRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelLifecycleRestoreController
{
    public function __construct(private readonly SuperAdminModelLifecycleService $lifecycle) {}

    public function store(ModelChangeRequest $request, ModelCatalog $model): JsonResponse
    {
        $model = $this->lifecycle->restore($request->admin(), $model, $request->string('reason')->toString());

        return ApiResponse::success(new SuperAdminModelResource($model->load(['routes', 'minPlan']))->resolve($request), 'Model restored.');
    }
}
