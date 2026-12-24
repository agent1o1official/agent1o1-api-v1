<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Answer 404 for the public API and its key pages while they are switched off. */
final class EnsurePublicApiEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config()->boolean('app.public_api_enabled'), 404);

        return $next($request);
    }
}
