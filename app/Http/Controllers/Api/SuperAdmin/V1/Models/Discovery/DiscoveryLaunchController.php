<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ModelLaunchReport;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

class DiscoveryLaunchController
{
    /**
     * How each model switched on in the last `days` days is doing in its
     * first week.
     */
    public function index(AdminRequest $request, ModelLaunchReport $report): JsonResponse
    {
        $validated = $request->validate(['days' => ['sometimes', 'integer', 'between:1,90']]);

        return ApiResponse::success($report->recent(Cast::int(($validated['days'] ?? 30))));
    }
}
