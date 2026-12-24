<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\OperationsTask;
use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Http\JsonResponse;

/** Put a task off for a while. */
final readonly class TaskSnoozeController
{
    public function __construct(private OperationsBoard $board) {}

    /** Snooze it. */
    public function store(AdminRequest $request, OperationsTask $task): JsonResponse
    {
        $request->validate(['until' => ['required', 'date', 'after:now', 'before:+90 days']]);
        $this->board->snooze($request->admin(), $task, $request->date('until') ?? now());

        return ApiResponse::success(null, 'Task snoozed.');
    }
}
