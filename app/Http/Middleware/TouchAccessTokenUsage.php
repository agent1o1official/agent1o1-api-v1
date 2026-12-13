<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Auth\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep each session's last-used time, address and device current for the sessions list.
 *
 * A row is written at most once every five minutes, so busy sessions don't write on every request.
 */
final class TouchAccessTokenUsage
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->bearerToken() === null || $request->routeIs('super-admin.*')) {
            return $response;
        }

        $user = $request->user('api');
        $token = $user instanceof User ? $user->token() : null;

        if (! $token instanceof AccessToken) {
            return $response;
        }

        Passport::token()->newQuery()
            ->whereKey($token->oauth_access_token_id)
            ->where(fn (Builder $query): Builder => $query->whereNull('last_used_at')->orWhere('last_used_at', '<=', now()->subMinutes(5)))
            ->update([
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent() === null ? null : mb_substr($request->userAgent(), 0, 500),
                'last_used_at' => now(),
            ]);

        return $response;
    }
}
