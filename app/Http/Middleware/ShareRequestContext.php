<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Share who is calling with Actions, jobs and logs.
 *
 * Actions never read the HTTP request, so the caller's address and device reach them through Context.
 */
final class ShareRequestContext
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('ip_address', $request->ip());
        Context::add('user_agent', $request->userAgent() === null ? null : mb_substr($request->userAgent(), 0, 500));

        return $next($request);
    }
}
