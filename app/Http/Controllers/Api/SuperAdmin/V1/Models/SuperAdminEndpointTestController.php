<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiEndpoint;
use App\Services\Admin\Models\SuperAdminEndpointService;
use Illuminate\Http\JsonResponse;

class SuperAdminEndpointTestController
{
    public function __construct(private readonly SuperAdminEndpointService $endpoints) {}

    /**
     * Asks the endpoint for its model list and keeps whether it answered.
     */
    public function store(AdminRequest $request, AiEndpoint $endpoint): JsonResponse
    {
        $result = $this->endpoints->test($request->admin(), $endpoint);

        return ApiResponse::success($result, $result['ok'] ? 'The endpoint answered.' : 'The endpoint did not answer.');
    }
}
