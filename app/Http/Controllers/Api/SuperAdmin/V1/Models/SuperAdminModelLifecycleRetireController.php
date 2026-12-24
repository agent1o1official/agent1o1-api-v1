<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\RetireModelRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelLifecycleRetireController
{
    public function __construct(private readonly SuperAdminModelLifecycleService $lifecycle) {}

    public function store(RetireModelRequest $request, ModelCatalog $model): JsonResponse
    {
        $summary = $this->lifecycle->retire(
            $request->admin(),
            $model,
            $request->filled('replacement_slug') ? $request->string('replacement_slug')->toString() : null,
            $request->string('reason')->toString(),
        );

        return ApiResponse::success($summary, 'Model retired.');
    }
}
