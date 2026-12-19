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

    /** Retry them: by queue, job class, when they failed and text in the error, when given. */
    public function store(ReasonRequest $request): JsonResponse
    {
        $request->validate(['queue' => ['sometimes', 'nullable', 'string', 'max:120'], 'job' => ['sometimes', 'nullable', 'string', 'max:255'], 'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'], 'search' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::success(['retried' => $this->failedJobs->retryAll($request->admin(), $request->filled('queue') ? $request->string('queue')->toString() : null, $request->reason(), [
            'job' => $request->filled('job') ? $request->string('job')->toString() : null,
            'from' => $request->filled('from') ? $request->date('from') : null,
            'to' => $request->filled('to') ? $request->date('to') : null,
            'search' => $request->filled('search') ? $request->string('search')->toString() : null,
        ])]);
    }
}
