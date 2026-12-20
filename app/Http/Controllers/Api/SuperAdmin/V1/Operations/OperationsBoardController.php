<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Http\JsonResponse;

/** Show the operator's board: the platform's checks and the tasks due. */
final readonly class OperationsBoardController
{
    public function __construct(private OperationsBoard $board) {}

    /** Show it. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->board->board($request->admin()));
    }
}
