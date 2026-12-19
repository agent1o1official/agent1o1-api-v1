<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\FailedJobs;
use Illuminate\Http\JsonResponse;

/** Retry failed jobs in bulk. */
final readonly class FailedJobRetryController
{
    public function __construct(private FailedJobs $failedJobs) {}

    /** Retry them, on one queue when given. */
    public function store(ReasonRequest $request): JsonResponse
    {
        return ApiResponse::success(['retried' => $this->failedJobs->retryAll($request->admin(), $request->filled('queue') ? $request->string('queue')->toString() : null, $request->reason())]);
    }
}
