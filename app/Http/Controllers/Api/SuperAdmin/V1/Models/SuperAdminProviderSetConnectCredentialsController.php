<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\ProviderConnectCredentialsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminProviderSettingsService;
use Illuminate\Http\JsonResponse;

/**
 * The provider kill switch (stop the platform's own key for a provider
 * everywhere at once, and start again: `SuperAdminProviderPauseService`),
 * and the switches for customers' own keys (`SuperAdminProviderSettingsService`).
 */
class SuperAdminProviderSetConnectCredentialsController
{
    public function __construct(
        private readonly SuperAdminProviderSettingsService $settings,
    ) {}

    public function update(ProviderConnectCredentialsRequest $request, string $provider): JsonResponse
    {
        $this->settings->setConnectCredentials(
            $request->admin(),
            $provider,
            $request->string('client_id')->toString(),
            $request->filled('client_secret') ? $request->string('client_secret')->toString() : null,
            $request->string('reason')->toString(),
        );

        return ApiResponse::success(null, 'Login app saved.');
    }
}
