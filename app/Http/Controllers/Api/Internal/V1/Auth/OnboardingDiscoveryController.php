<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Enums\Auth\DiscoverySource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Save how the member found us. */
final readonly class OnboardingDiscoveryController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Save it. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['source' => ['required', Rule::enum(DiscoverySource::class)]]);

        return ApiResponse::success($this->onboarding->answerDiscovery($user, DiscoverySource::from($request->string('source')->toString())));
    }
}
