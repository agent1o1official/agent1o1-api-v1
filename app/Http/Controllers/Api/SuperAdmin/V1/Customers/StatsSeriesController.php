<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Customers\PlatformStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Show one metric per day. */
final readonly class StatsSeriesController
{
    public function __construct(private PlatformStats $stats) {}

    /** Show it between two dates, the last thirty days by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['metric' => ['required', Rule::in(PlatformStats::METRICS)], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = $request->date('to') ?? now();
        $from = $request->date('from') ?? $to->subDays(29);

        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        return ApiResponse::success(['metric' => $request->string('metric')->toString(), 'series' => $this->stats->timeseries($request->string('metric')->toString(), $from, $to)]);
    }
}
