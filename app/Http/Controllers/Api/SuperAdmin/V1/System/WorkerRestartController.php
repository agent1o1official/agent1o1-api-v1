<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

/** Restart the queue workers, so they pick up new code. */
final readonly class WorkerRestartController
{
    public function __construct(private AdminAudit $audit) {}

    /** Restart them gracefully, after their current job. */
    public function store(ReasonRequest $request): JsonResponse
    {
        Artisan::call(config()->string('queue.default') === 'redis' ? 'horizon:terminate' : 'queue:restart');
        $this->audit->record($request->admin(), 'system.workers.restarted', reason: $request->reason());

        return ApiResponse::success(null, 'Workers will restart after their current job.');
    }
}
