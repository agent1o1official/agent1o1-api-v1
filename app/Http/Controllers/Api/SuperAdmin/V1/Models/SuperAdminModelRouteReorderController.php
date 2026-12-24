<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\ReorderRoutesRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

class SuperAdminModelRouteReorderController
{
    public function __construct(
        private readonly SuperAdminModelService $models,
    ) {}

    public function store(ReorderRoutesRequest $request, ModelCatalog $model): JsonResponse
    {
        $model = $this->models->reorder(
            $request->admin(),
            $model,
            Cast::strings($request->array('route_ids')),
            $request->string('reason')->toString(),
        );

        return ApiResponse::success(new SuperAdminModelResource($model->load(['routes', 'minPlan']))->resolve($request), 'Routes reordered.');
    }
}
