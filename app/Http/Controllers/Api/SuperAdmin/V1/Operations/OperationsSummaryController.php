<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Operations;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Http\JsonResponse;

/** Count what needs doing on the operations board, for the panel's badge. */
final readonly class OperationsSummaryController
{
    public function __construct(private OperationsBoard $board) {}

    /** Count it. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->board->summary($request->admin()));
    }
}
