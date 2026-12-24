<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\ModelChangeRequest;
use App\Http\Requests\Admin\Models\StoreRouteRequest;
use App\Http\Requests\Admin\Models\UpdateRouteRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\Operations\ModelRouteDescriber;
use App\Services\Admin\Models\SuperAdminModelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class SuperAdminModelRouteController
{
    public function __construct(
        private readonly SuperAdminModelService $models,
        private readonly ModelRouteDescriber $describer,
    ) {}

    public function store(StoreRouteRequest $request, ModelCatalog $model): JsonResponse
    {
        /** @var array{execution_provider: string, execution_model_id: string, priority?: int, is_enabled?: bool, member_label?: ?string, member_selectable?: bool} $payload */
        $payload = $request->safe()->only(['execution_provider', 'execution_model_id', 'priority', 'is_enabled', 'member_label', 'member_selectable']);
        $route = $this->models->addRoute(
            $request->admin(),
            $model,
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::created($this->describer->describe($route), 'Route added.');
    }

    public function update(UpdateRouteRequest $request, ModelCatalog $model, ModelRoute $route): JsonResponse
    {
        /** @var array{priority?: int, is_enabled?: bool, options?: array<string, mixed>|null, member_label?: ?string, member_selectable?: bool} $payload */
        $payload = $request->safe()->only(['priority', 'is_enabled', 'options', 'member_label', 'member_selectable']);
        $route = $this->models->updateRoute(
            $request->admin(),
            $model,
            $route,
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::success($this->describer->describe($route), 'Route updated.');
    }

    public function destroy(ModelChangeRequest $request, ModelCatalog $model, ModelRoute $route): Response
    {
        $this->models->removeRoute($request->admin(), $model, $route, $request->string('reason')->toString());

        return ApiResponse::noContent();
    }
}
