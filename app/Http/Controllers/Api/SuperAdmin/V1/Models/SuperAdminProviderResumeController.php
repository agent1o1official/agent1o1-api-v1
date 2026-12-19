<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminProviderPauseService;
use Illuminate\Http\JsonResponse;

/**
 * The provider kill switch (stop the platform's own key for a provider
 * everywhere at once, and start again: `SuperAdminProviderPauseService`),
 * and the switches for customers' own keys (`SuperAdminProviderSettingsService`).
 */
class SuperAdminProviderResumeController
{
    public function __construct(
        private readonly SuperAdminProviderPauseService $pauses,
    ) {}

    public function store(ReasonRequest $request, string $provider): JsonResponse
    {
        $this->pauses->resume($request->admin(), $provider, $request->string('reason')->toString());

        return ApiResponse::success(null, 'Provider resumed.');
    }
}
