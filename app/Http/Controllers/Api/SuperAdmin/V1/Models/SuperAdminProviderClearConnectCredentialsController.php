<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminProviderSettingsService;
use Illuminate\Http\JsonResponse;

/**
 * The provider kill switch (stop the platform's own key for a provider
 * everywhere at once, and start again: `SuperAdminProviderPauseService`),
 * and the switches for customers' own keys (`SuperAdminProviderSettingsService`).
 */
class SuperAdminProviderClearConnectCredentialsController
{
    public function __construct(
        private readonly SuperAdminProviderSettingsService $settings,
    ) {}

    public function destroy(StepUpRequest $request, string $provider): JsonResponse
    {
        $this->settings->clearConnectCredentials($request->admin(), $provider, $request->string('reason')->toString());

        return ApiResponse::success(null, 'Login app removed. The .env values, if any, are used again.');
    }
}
