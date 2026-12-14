<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Operations\ModelProviderOverview;
use Illuminate\Http\JsonResponse;

/**
 * The read-only views of the model setup: what is wrong, what is connected,
 * what workspaces bring, what is used and what it earns.
 */
class SuperAdminModelInsightProvidersController
{
    public function index(ModelProviderOverview $providers): JsonResponse
    {
        return ApiResponse::success($providers->list());
    }
}
