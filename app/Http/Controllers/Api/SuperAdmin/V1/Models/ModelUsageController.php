<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\ModelUsage;
use Illuminate\Http\JsonResponse;

/** Show how much each model was used and what it cost the platform. */
final readonly class ModelUsageController
{
    public function __construct(private ModelUsage $usage) {}

    /** Show it for the last days, thirty by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->usage->byModel(max(1, min($request->integer('days', 30), 365))));
    }
}
