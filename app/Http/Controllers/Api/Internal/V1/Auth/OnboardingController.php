<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show a member's onboarding, and hide it without finishing. */
final readonly class OnboardingController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Show it. */
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success($this->onboarding->state($user));
    }

    /** Hide it. */
    public function destroy(#[CurrentUser] User $user): JsonResponse
    {
        $this->onboarding->dismiss($user);

        return ApiResponse::success($this->onboarding->state($user), 'Onboarding hidden.');
    }
}
