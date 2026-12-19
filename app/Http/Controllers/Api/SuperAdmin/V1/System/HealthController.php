<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\HealthChecks;
use Illuminate\Http\JsonResponse;

/** Run the health checks now. */
final readonly class HealthController
{
    public function __construct(private HealthChecks $health) {}

    /** Run them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->health->run());
    }
}
