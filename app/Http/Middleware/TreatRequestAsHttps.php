<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Take every request in production as https when the app's address is, as it reaches the app over plain http from the proxy.
 *
 * Otherwise a signed link, made from the https address, never matches the request that opens it.
 */
final class TreatRequestAsHttps
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && str_starts_with(config()->string('app.url'), 'https://')) {
            $request->server->set('HTTPS', 'on');
            $request->headers->set('X-Forwarded-Proto', 'https');
            $request->headers->set('X-Forwarded-Port', '443');
        }

        return $next($request);
    }
}
