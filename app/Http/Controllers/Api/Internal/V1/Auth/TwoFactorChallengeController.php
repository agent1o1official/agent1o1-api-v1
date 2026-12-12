<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\CompleteTwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorCodeRequest;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;

/** Finish sign-ins that need a two-factor code. */
final class TwoFactorChallengeController extends Controller
{
    /** Check the code and sign in. */
    public function store(TwoFactorCodeRequest $request, CompleteTwoFactorChallenge $completeTwoFactorChallenge): JsonResponse
    {
        return AuthResponse::signedIn(
            $completeTwoFactorChallenge->handle($request->string('challenge_token')->toString(), $request->string('code')->toString()),
            'Logged in successfully.',
        );
    }
}
