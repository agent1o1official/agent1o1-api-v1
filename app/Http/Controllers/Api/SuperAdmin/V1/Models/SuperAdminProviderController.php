<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\UpdateProviderSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminProviderSettingsService;
use Illuminate\Http\JsonResponse;

/**
 * The provider kill switch (stop the platform's own key for a provider
 * everywhere at once, and start again: `SuperAdminProviderPauseService`),
 * and the switches for customers' own keys (`SuperAdminProviderSettingsService`).
 */
class SuperAdminProviderController
{
    public function __construct(
        private readonly SuperAdminProviderSettingsService $settings,
    ) {}

    /**
     * Changes the switches for customers' own keys (`AiProviderSettings`).
     * Turning customer keys off needs a fresh authenticator code, and can tell
     * the workspaces that have a key for it (`notify`).
     */
    public function update(UpdateProviderSettingsRequest $request, string $provider): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->safe()->only(SuperAdminProviderSettingsService::FIELDS);
        $setting = $this->settings->update(
            $request->admin(),
            $provider,
            $payload,
            $request->string('reason')->toString(),
            $request->string('notify', 'none')->toString(),
        );

        return ApiResponse::success(['provider' => $setting->provider], 'Provider settings saved.');
    }
}
