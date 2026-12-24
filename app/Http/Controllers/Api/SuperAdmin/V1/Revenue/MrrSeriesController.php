<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueMetrics;
use Illuminate\Http\JsonResponse;

/** Show monthly recurring revenue per day, week or month. */
final readonly class MrrSeriesController
{
    public function __construct(private RevenueMetrics $metrics) {}

    /** Show it. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['granularity' => ['sometimes', 'in:day,week,month']]);
        $every = match ($request->string('granularity')->toString()) {
            'week' => 'week',
            'month' => 'month',
            default => 'day',
        };

        return ApiResponse::success($this->metrics->series(now()->subDays(max(1, min($request->integer('days', 30), 365)) - 1), now(), $every));
    }
}
