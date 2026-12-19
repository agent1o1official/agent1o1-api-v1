<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\OperationsTaskEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List what was done and put off on the operations board, newest first. */
final readonly class OperationsHistoryController
{
    /** List it, for one task when asked. */
    public function index(AdminRequest $request): JsonResponse
    {
        $entries = OperationsTaskEntry::query()->with(['admin:id,name', 'task:id,title,key'])
            ->when($request->filled('task_id'), fn (Builder $query): Builder => $query->where('operations_task_id', $request->string('task_id')->toString()))
            ->latest('created_at')->paginate($request->perPage(50));

        return ApiResponse::success(['data' => $entries->items(), 'total' => $entries->total()]);
    }
}
