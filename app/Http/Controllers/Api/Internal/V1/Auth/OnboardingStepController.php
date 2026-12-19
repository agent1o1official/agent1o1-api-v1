<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Enums\Auth\OnboardingStep;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Move past a finished onboarding step, or put one off. */
final readonly class OnboardingStepController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Move past it. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['step' => ['required', Rule::enum(OnboardingStep::class)]]);

        return ApiResponse::success($this->onboarding->continue($user, OnboardingStep::from($request->string('step')->toString())));
    }

    /** Put it off. */
    public function destroy(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['step' => ['required', Rule::enum(OnboardingStep::class)]]);

        return ApiResponse::success($this->onboarding->skip($user, OnboardingStep::from($request->string('step')->toString())));
    }
}
