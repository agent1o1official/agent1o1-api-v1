<?php

declare(strict_types=1);

namespace App\Http\Responses\Auth;

use App\Data\Auth\IssuedTokens;
use App\Data\Auth\SignedIn;
use App\Http\Resources\Auth\TokensResource;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Cookie;

/** Answer sign-ins with the access token in the body and the refresh token in a cookie. */
final class AuthResponse
{
    public const string REFRESH_COOKIE = 'refresh_token';

    /** Answer a sign-in with the user and their tokens. */
    public static function signedIn(SignedIn $signedIn, string $message, int $status = 200): JsonResponse
    {
        return ApiResponse::success([
            'user' => UserResource::make($signedIn->user),
            'tokens' => TokensResource::make($signedIn->tokens),
        ], $message, $status)->withCookie(self::refreshCookie($signedIn->tokens));
    }

    /** Answer a refresh with the new tokens. */
    public static function refreshed(IssuedTokens $tokens): JsonResponse
    {
        return ApiResponse::success(['tokens' => TokensResource::make($tokens)])
            ->withCookie(self::refreshCookie($tokens));
    }

    /** Answer a sign-out and clear the refresh token cookie. */
    public static function signedOut(): Response
    {
        return ApiResponse::noContent()->withoutCookie(self::REFRESH_COOKIE);
    }

    /** Keep the refresh token in a cookie scripts can't read. */
    private static function refreshCookie(IssuedTokens $tokens): Cookie
    {
        return cookie(
            name: self::REFRESH_COOKIE,
            value: $tokens->refreshToken,
            minutes: 60 * 24 * 30,
            secure: true,
            httpOnly: true,
            sameSite: 'none',
        );
    }
}
