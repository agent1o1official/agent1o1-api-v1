<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add the headers that keep a browser from misusing a response, leaving any a controller set itself.
 *
 * The API answers with JSON or files, so nothing in them may load anything or be shown in a frame; the few pages it
 * serves may style themselves and post back. Horizon and Pulse need their scripts, so they only get the frame rule.
 */
final class SecurityHeaders
{
    private const int HSTS_SECONDS = 31_536_000;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()'];

        if (! $response->headers->has('Content-Security-Policy')) {
            $isPage = str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
            $headers += $request->is('api/*')
                ? ['Content-Security-Policy' => "default-src 'none'; ".($isPage ? "style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; " : '')."frame-ancestors 'none'", 'X-Frame-Options' => 'DENY']
                : ['X-Frame-Options' => 'SAMEORIGIN'];
        }

        if (app()->isProduction() && str_starts_with(config()->string('app.url'), 'https://')) {
            $headers['Strict-Transport-Security'] = 'max-age='.self::HSTS_SECONDS.'; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
