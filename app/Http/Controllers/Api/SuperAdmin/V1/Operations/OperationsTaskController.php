<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\OperationsTaskRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\OperationsTask;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Add, change and remove operations tasks. */
final readonly class OperationsTaskController
{
    public function __construct(private AdminAudit $audit) {}

    /** List every task, switched off ones included. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(OperationsTask::query()->orderBy('sort_order')->orderBy('title')->get()->toArray());
    }

    /** Add one. */
    public function store(OperationsTaskRequest $request): JsonResponse
    {
        $task = OperationsTask::query()->create([...$request->details(), 'created_by' => $request->admin()->id]);
        $this->audit->record($request->admin(), 'operations.task.created', $task, null, $request->details());

        return ApiResponse::created($task->toArray());
    }

    /** Change one. */
    public function update(OperationsTaskRequest $request, OperationsTask $task): JsonResponse
    {
        $original = $task->getAttributes();
        $task->update($request->details());
        $this->audit->recordChanges($request->admin(), 'operations.task.updated', $task, $original);

        return ApiResponse::success($task->toArray());
    }

    /** Remove one. */
    public function destroy(AdminRequest $request, OperationsTask $task): Response
    {
        $this->audit->record($request->admin(), 'operations.task.deleted', $task, $task->only(['title', 'cadence']));
        $task->delete();

        return ApiResponse::noContent();
    }
}
