<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ExchangeSignInCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SignInCodeRequest;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;

/** Finish social sign-ins on the frontend. */
final class SocialExchangeController extends Controller
{
    /** Swap the one-time code for tokens. */
    public function store(SignInCodeRequest $request, ExchangeSignInCode $exchangeSignInCode): JsonResponse
    {
        return AuthResponse::signedIn($exchangeSignInCode->handle($request->string('code')->toString()), 'Logged in successfully.');
    }
}
