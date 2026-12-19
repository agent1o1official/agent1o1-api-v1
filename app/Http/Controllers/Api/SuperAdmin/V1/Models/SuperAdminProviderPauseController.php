<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminProviderPauseService;
use Illuminate\Http\JsonResponse;

/**
 * The provider kill switch (stop the platform's own key for a provider
 * everywhere at once, and start again: `SuperAdminProviderPauseService`),
 * and the switches for customers' own keys (`SuperAdminProviderSettingsService`).
 */
class SuperAdminProviderPauseController
{
    public function __construct(
        private readonly SuperAdminProviderPauseService $pauses,
    ) {}

    /**
     * Needs a reason and a fresh authenticator code: it changes what every
     * customer can use, straight away.
     */
    public function store(StepUpRequest $request, string $provider): JsonResponse
    {
        $pause = $this->pauses->pause($request->admin(), $provider, $request->string('reason')->toString());

        return ApiResponse::success([
            'provider' => $pause->provider,
            'reason' => $pause->reason,
            'paused_at' => $pause->paused_at,
        ], 'Provider paused. Calls on the platform\'s key for it stop now; workspaces\' own keys are unaffected.');
    }
}
