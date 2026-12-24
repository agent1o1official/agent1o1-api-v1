<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\DeprecateModelRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;

class SuperAdminModelLifecycleDeprecateController
{
    public function __construct(private readonly SuperAdminModelLifecycleService $lifecycle) {}

    public function store(DeprecateModelRequest $request, ModelCatalog $model): JsonResponse
    {
        $model = $this->lifecycle->deprecate(
            $request->admin(),
            $model,
            $request->string('replacement_slug')->toString(),
            Date::parse($request->string('retires_at')->toString()),
            $request->string('reason')->toString(),
        );

        return ApiResponse::success(new SuperAdminModelResource($model->load(['routes', 'minPlan']))->resolve($request), 'Retirement announced.');
    }
}
