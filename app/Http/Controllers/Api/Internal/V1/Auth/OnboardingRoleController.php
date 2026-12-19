<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Enums\Auth\JobRole;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Save the member's role during onboarding. */
final readonly class OnboardingRoleController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Save it. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['role' => ['required', Rule::enum(JobRole::class)]]);

        return ApiResponse::success($this->onboarding->chooseRole($user, JobRole::from($request->string('role')->toString())));
    }
}
