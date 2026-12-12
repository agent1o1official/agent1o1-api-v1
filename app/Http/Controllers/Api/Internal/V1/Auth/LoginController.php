<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\LogIn;
use App\Data\Auth\TwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;

/** Sign people in. */
final class LoginController extends Controller
{
    /** Sign in with an email and password, or ask for a two-factor code. */
    public function store(LoginRequest $request, LogIn $logIn): JsonResponse
    {
        $result = $logIn->handle($request->string('email')->toString(), $request->string('password')->toString());

        if ($result instanceof TwoFactorChallenge) {
            return ApiResponse::success(['two_factor_challenge' => $result->token], 'Two-factor authentication code required.');
        }

        return AuthResponse::signedIn($result, 'Logged in successfully.');
    }
}
