<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\ModelRouteRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\ModelAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Add, change and remove the provider routes that run a model. */
final readonly class ModelRouteController
{
    public function __construct(private ModelAdmin $models) {}

    /** Add one. */
    public function store(ModelRouteRequest $request, ModelCatalog $model): JsonResponse
    {
        return ApiResponse::created($this->models->save($request->admin(), new ModelRoute(['model_catalog_id' => $model->id]), $request->details(), 'models.route')->toArray());
    }

    /** Change one. */
    public function update(ModelRouteRequest $request, ModelRoute $route): JsonResponse
    {
        return ApiResponse::success($this->models->save($request->admin(), $route, $request->details(), 'models.route')->toArray());
    }

    /** Remove one. */
    public function destroy(ReasonRequest $request, ModelRoute $route): Response
    {
        $this->models->deleteRoute($request->admin(), $route, $request->reason());

        return ApiResponse::noContent();
    }
}
