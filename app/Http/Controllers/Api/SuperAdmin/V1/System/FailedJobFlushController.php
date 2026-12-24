<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\FlushFailedJobsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\FailedJobs;
use Illuminate\Http\JsonResponse;

/** Forget failed jobs in bulk. */
final readonly class FailedJobFlushController
{
    public function __construct(private FailedJobs $failedJobs) {}

    /** Forget them, on one queue or older than some hours when given. */
    public function store(FlushFailedJobsRequest $request): JsonResponse
    {
        return ApiResponse::success(['deleted' => $this->failedJobs->flush($request->admin(), $request->filled('queue') ? $request->string('queue')->toString() : null, $request->filled('older_than_hours') ? $request->integer('older_than_hours') : null, $request->reason())]);
    }
}
