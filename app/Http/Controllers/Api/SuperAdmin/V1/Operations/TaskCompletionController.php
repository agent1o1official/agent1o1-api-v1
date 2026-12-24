<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\OperationsTask;
use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Mark a task done for this period, or undo it. */
final readonly class TaskCompletionController
{
    public function __construct(private OperationsBoard $board) {}

    /** Mark it done. */
    public function store(AdminRequest $request, OperationsTask $task): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return ApiResponse::created($this->board->complete($request->admin(), $task, $request->filled('note') ? $request->string('note')->toString() : null)->toArray());
    }

    /** Undo it. */
    public function destroy(AdminRequest $request, OperationsTask $task): Response
    {
        $this->board->reopen($request->admin(), $task);

        return ApiResponse::noContent();
    }
}
