<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Auth\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answer 401 when a page open to visitors is asked for with a sign-in that no longer works.
 *
 * The caller then refreshes its sign-in and asks again, rather than being shown what a visitor sees.
 */
final class RejectInvalidToken
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() !== null && ! $request->user('api') instanceof User) {
            throw new AuthenticationException(guards: ['api']);
        }

        return $next($request);
    }
}
