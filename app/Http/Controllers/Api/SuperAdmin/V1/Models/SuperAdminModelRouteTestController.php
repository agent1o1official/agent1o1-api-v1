<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\SuperAdminModelService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelRouteTestController
{
    public function __construct(
        private readonly SuperAdminModelService $models,
    ) {}

    /**
     * Sends the route one tiny real prompt (a fraction of a cent) on the
     * platform's own key and keeps the outcome on the route.
     */
    public function store(AdminRequest $request, ModelCatalog $model, ModelRoute $route): JsonResponse
    {
        $result = $this->models->testRoute($request->admin(), $model, $route);

        return ApiResponse::success($result, $result['ok'] ? 'The route answered.' : 'The route did not answer.');
    }
}
