<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\Backup;
use App\Services\Admin\System\Backups;
use Illuminate\Http\JsonResponse;

/** List backups, show one, and run one now. */
final readonly class BackupController
{
    public function __construct(private Backups $backups) {}

    /** List them, newest first. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = Backup::query()->latest()->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (Backup $backup): array => $backup->toArray(), $page->items())), 'total' => $page->total(), 'enabled' => config()->boolean('backups.enabled')]);
    }

    /** Show one. */
    public function show(Backup $backup): JsonResponse
    {
        return ApiResponse::success($backup->toArray());
    }

    /** Start one now, on the queue. */
    public function store(AdminRequest $request): JsonResponse
    {
        return ApiResponse::created($this->backups->queue($request->admin())->toArray());
    }
}
