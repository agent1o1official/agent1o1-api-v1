<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Admin\BackupStatus;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\Backup;
use Illuminate\Http\JsonResponse;

/** Sum up backups: the last good one and the last failure, how many ran lately and the space they take. */
final readonly class BackupSummaryController
{
    /** Sum them up. */
    public function index(): JsonResponse
    {
        $completed = Backup::query()->where('status', BackupStatus::Completed);
        $last = (clone $completed)->latest('finished_at')->first();
        $failed = Backup::query()->where('status', BackupStatus::Failed)->latest('created_at')->first();

        return ApiResponse::success([
            'enabled' => config()->boolean('backups.enabled'),
            'last_completed' => $last?->only(['id', 'finished_at', 'size_bytes', 'disk']),
            'last_failed' => $failed?->only(['id', 'created_at', 'error']),
            'completed_last_30_days' => (clone $completed)->where('finished_at', '>=', now()->subDays(30))->count(),
            'failed_last_30_days' => Backup::query()->where('status', BackupStatus::Failed)->where('created_at', '>=', now()->subDays(30))->count(),
            'total_size_bytes' => (int) (clone $completed)->sum('size_bytes'),
            'healthy' => ! config()->boolean('backups.enabled') || ($last instanceof Backup && $last->finished_at?->gt(now()->subHours(26)) === true),
        ]);
    }
}
