<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\Backup;
use App\Services\Admin\System\Backups;
use Illuminate\Http\JsonResponse;

/** Give a short-lived link to download a backup. */
final readonly class BackupDownloadController
{
    public function __construct(private Backups $backups) {}

    /** Make the link. */
    public function store(StepUpRequest $request, Backup $backup): JsonResponse
    {
        return ApiResponse::success(['url' => $this->backups->downloadUrl($request->admin(), $backup, $request->reason()), 'expires_in_minutes' => config()->integer('backups.download_url_ttl_minutes')]);
    }
}
