<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\System\OperationsHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

/** Show Horizon's state, and pause or continue it. */
final readonly class HorizonController
{
    public function __construct(private OperationsHealth $health, private AdminAudit $audit) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->health->horizon());
    }

    /** Pause processing. */
    public function store(ReasonRequest $request): JsonResponse
    {
        Artisan::call('horizon:pause');
        $this->audit->record($request->admin(), 'system.horizon.paused', reason: $request->reason());

        return ApiResponse::success(null, 'Horizon paused.');
    }

    /** Continue processing. */
    public function destroy(ReasonRequest $request): JsonResponse
    {
        Artisan::call('horizon:continue');
        $this->audit->record($request->admin(), 'system.horizon.continued', reason: $request->reason());

        return ApiResponse::success(null, 'Horizon continued.');
    }
}
