<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\LiveOperations;
use Illuminate\Http\JsonResponse;

/** Show what the AI platform is doing right now. */
final readonly class LiveOperationsController
{
    public function __construct(private LiveOperations $live) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->live->snapshot());
    }
}
