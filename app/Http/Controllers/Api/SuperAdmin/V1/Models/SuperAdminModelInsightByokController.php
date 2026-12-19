<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Operations\ByokOverview;
use Illuminate\Http\JsonResponse;

/**
 * The read-only views of the model setup: what is wrong, what is connected,
 * what workspaces bring, what is used and what it earns.
 */
class SuperAdminModelInsightByokController
{
    public function index(ByokOverview $overview): JsonResponse
    {
        return ApiResponse::success($overview->report());
    }
}
