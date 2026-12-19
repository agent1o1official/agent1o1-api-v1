<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\Models\StoreEndpointRequest;
use App\Http\Requests\Admin\Models\UpdateEndpointRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Resources\Admin\Models\SuperAdminEndpointResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiEndpoint;
use App\Services\Admin\Models\SuperAdminEndpointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class SuperAdminEndpointController
{
    public function __construct(private readonly SuperAdminEndpointService $endpoints) {}

    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(
            SuperAdminEndpointResource::collection(AiEndpoint::query()->orderBy('slug')->get())->resolve($request),
        );
    }

    public function store(StoreEndpointRequest $request): JsonResponse
    {
        /** @var array{slug: string, name: string, base_url: string, api_key?: ?string, notes?: ?string, is_enabled?: bool, workspace_requests_per_minute?: ?int, total_requests_per_minute?: ?int} $payload */
        $payload = $request->safe()->except(['reason', 'totp_code']);
        $endpoint = $this->endpoints->create(
            $request->admin(),
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::created(new SuperAdminEndpointResource($endpoint)->resolve($request), 'Endpoint added.');
    }

    public function update(UpdateEndpointRequest $request, AiEndpoint $endpoint): JsonResponse
    {
        /** @var array{name?: string, base_url?: string, api_key?: ?string, clear_api_key?: bool, notes?: ?string, is_enabled?: bool, workspace_requests_per_minute?: ?int, total_requests_per_minute?: ?int} $payload */
        $payload = $request->safe()->except(['reason', 'totp_code']);
        $endpoint = $this->endpoints->update(
            $request->admin(),
            $endpoint,
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::success(new SuperAdminEndpointResource($endpoint)->resolve($request), 'Endpoint updated.');
    }

    public function destroy(StepUpRequest $request, AiEndpoint $endpoint): Response
    {
        $this->endpoints->delete($request->admin(), $endpoint, $request->string('reason')->toString());

        return ApiResponse::noContent();
    }
}
