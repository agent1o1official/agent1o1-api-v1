<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ExchangeSignInCode;
use App\Data\Auth\TwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SignInCodeRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\Auth\AuthResponse;
use App\Services\Auth\SocialSignInState;
use Illuminate\Http\JsonResponse;

/** Finish social sign-ins on the frontend. */
final class SocialExchangeController extends Controller
{
    /** Swap the one-time code for tokens. */
    public function store(SignInCodeRequest $request, ExchangeSignInCode $exchangeSignInCode): JsonResponse
    {
        $state = $request->cookie(SocialSignInState::COOKIE);
        $result = $exchangeSignInCode->handle($request->string('code')->toString(), is_string($state) ? $state : null);

        if ($result instanceof TwoFactorChallenge) {
            return ApiResponse::success(['two_factor_challenge' => $result->token], 'Two-factor authentication code required.');
        }

        return AuthResponse::signedIn($result, 'Logged in successfully.');
    }
}
