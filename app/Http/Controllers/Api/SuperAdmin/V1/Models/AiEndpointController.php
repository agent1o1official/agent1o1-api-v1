<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AiEndpointRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiEndpoint;
use App\Services\Admin\Models\ModelAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, add, change and remove operator endpoints. */
final readonly class AiEndpointController
{
    public function __construct(private ModelAdmin $models) {}

    /** List them; keys are never shown. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(AiEndpoint::query()->orderBy('name')->get()->toArray());
    }

    /** Add one. */
    public function store(AiEndpointRequest $request): JsonResponse
    {
        return ApiResponse::created($this->models->saveEndpoint($request->admin(), new AiEndpoint, $request->details())->toArray());
    }

    /** Change one; an empty key keeps the one saved. */
    public function update(AiEndpointRequest $request, AiEndpoint $endpoint): JsonResponse
    {
        return ApiResponse::success($this->models->saveEndpoint($request->admin(), $endpoint, $request->details())->toArray());
    }

    /** Remove one no route uses. */
    public function destroy(ReasonRequest $request, AiEndpoint $endpoint): Response
    {
        $this->models->deleteEndpoint($request->admin(), $endpoint, $request->reason());

        return ApiResponse::noContent();
    }
}
