<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SystemHealthSnapshot;
use Illuminate\Http\JsonResponse;

/** Show how health changed over time. */
final readonly class HealthHistoryController
{
    /** List snapshots for the last hours, a day by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        $hours = max(1, min($request->integer('hours', 24), 720));

        return ApiResponse::success(SystemHealthSnapshot::query()->where('created_at', '>=', now()->subHours($hours))->latest()->limit(500)->get(['id', 'status', 'checks', 'created_at'])->toArray());
    }
}
