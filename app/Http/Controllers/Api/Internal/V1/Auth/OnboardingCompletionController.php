<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Finish onboarding. */
final readonly class OnboardingCompletionController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Finish it. */
    public function store(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success($this->onboarding->complete($user), 'Onboarding finished.');
    }
}
