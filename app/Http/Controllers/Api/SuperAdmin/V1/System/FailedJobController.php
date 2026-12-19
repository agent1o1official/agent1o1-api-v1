<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\FailedJobs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, show, retry and forget failed jobs. */
final readonly class FailedJobController
{
    public function __construct(private FailedJobs $failedJobs) {}

    /** List them. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = $this->failedJobs->paginate($request->filled('queue') ? $request->string('queue')->toString() : null, $request->filled('q') ? $request->string('q')->toString() : null, $request->perPage());

        return ApiResponse::success(['data' => $page->items(), 'total' => $page->total()]);
    }

    /**
     * Show one, secrets hidden.
     *
     * @throws AdminRefused
     */
    public function show(string $uuid): JsonResponse
    {
        return ApiResponse::success($this->failedJobs->find($uuid) ?? throw new AdminRefused('No failed job with that id.', 404));
    }

    /** Retry one. */
    public function update(ReasonRequest $request, string $uuid): JsonResponse
    {
        $this->failedJobs->retry($request->admin(), $uuid, $request->reason());

        return ApiResponse::success(null, 'Job put back on its queue.');
    }

    /** Forget one. */
    public function destroy(ReasonRequest $request, string $uuid): Response
    {
        $this->failedJobs->forget($request->admin(), $uuid, $request->reason());

        return ApiResponse::noContent();
    }
}
