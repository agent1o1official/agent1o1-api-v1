<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\RefreshTokens;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Renew access tokens. */
final class RefreshTokenController extends Controller
{
    /** Swap the refresh token cookie for new tokens. */
    public function store(Request $request, RefreshTokens $refreshTokens): JsonResponse
    {
        $refreshToken = $request->cookie(AuthResponse::REFRESH_COOKIE);

        if (! is_string($refreshToken) || $refreshToken === '') {
            return ApiResponse::unauthorized('Missing refresh token.');
        }

        return AuthResponse::refreshed($refreshTokens->handle($refreshToken));
    }
}
