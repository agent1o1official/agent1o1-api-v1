<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\FailedJobs;
use Illuminate\Http\JsonResponse;

/** Summarise failed jobs by queue and job over the last hours. */
final readonly class FailedJobSummaryController
{
    public function __construct(private FailedJobs $failedJobs) {}

    /** Show it, for the last day by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->failedJobs->summarise(max(1, min($request->integer('hours', 24), 720))));
    }
}
