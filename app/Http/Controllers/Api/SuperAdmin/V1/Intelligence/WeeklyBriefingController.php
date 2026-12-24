<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\WeeklyBriefing;
use Illuminate\Http\JsonResponse;

/** Show this week's briefing without waiting for Monday's email. */
final readonly class WeeklyBriefingController
{
    public function __construct(private WeeklyBriefing $briefing) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->briefing->build());
    }
}
