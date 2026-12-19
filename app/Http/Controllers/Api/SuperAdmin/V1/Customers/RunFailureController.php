<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Customers\RunModeration;
use Illuminate\Http\JsonResponse;

/** Show the most common failure messages of recent runs. */
final readonly class RunFailureController
{
    public function __construct(private RunModeration $runs) {}

    /** List them for the last days, seven by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        $days = max(1, min($request->integer('days', 7), 90));

        return ApiResponse::success(['days' => $days, 'errors' => $this->runs->failureSummary($days)]);
    }
}
