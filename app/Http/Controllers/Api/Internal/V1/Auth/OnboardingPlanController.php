<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Confirm the plan during onboarding. */
final readonly class OnboardingPlanController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Confirm it. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['plan' => ['required', 'string', 'max:80']]);

        return ApiResponse::success($this->onboarding->choosePlan($user, $request->string('plan')->toString()));
    }
}
