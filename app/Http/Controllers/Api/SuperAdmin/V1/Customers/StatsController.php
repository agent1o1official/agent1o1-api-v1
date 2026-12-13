<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Customers\PlatformStats;
use Illuminate\Http\JsonResponse;

/** Show the dashboard's headline numbers. */
final readonly class StatsController
{
    public function __construct(private PlatformStats $stats) {}

    /** Show them for the last days, thirty by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->stats->overview(max(1, min($request->integer('days', 30), 365))));
    }
}
