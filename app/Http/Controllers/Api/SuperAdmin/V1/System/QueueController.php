<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\FailedJobs;
use App\Services\Admin\System\QueueInspector;
use Illuminate\Http\JsonResponse;

/** Show queue sizes and failed jobs per queue. */
final readonly class QueueController
{
    public function __construct(private QueueInspector $queues, private FailedJobs $failedJobs) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['queues' => $this->queues->queues(), 'failed_jobs' => $this->failedJobs->count()]);
    }
}
