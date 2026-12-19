<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\TwoFactorChallengeRequest;
use App\Http\Responses\Admin\SignedInResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Answer the two-factor challenge for the real tokens. */
final readonly class TwoFactorChallengeController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Complete sign-in. */
    public function store(TwoFactorChallengeRequest $request): JsonResponse
    {
        return SignedInResponse::make($this->signIn->completeChallenge($request->string('challenge_token')->toString(), $request->string('code')->toString(), $request->ip()), 'Logged in successfully.');
    }
}
