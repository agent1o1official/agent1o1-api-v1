<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use Illuminate\Http\Request;

/**
 * Whether a request comes from a developer's own machine: the app runs in the local environment and was reached by a loopback or development host.
 *
 * Safeguards relaxed for development ask this instead of checking APP_ENV
 * alone, so a server reached by a public name but left on APP_ENV=local stays
 * locked down instead of silently open.
 */
final readonly class LocalDevelopmentRequest
{
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];

    private const array DEVELOPMENT_SUFFIXES = ['.test', '.localhost'];

    /** Determine whether the request is local development. */
    public function matches(Request $request): bool
    {
        return app()->environment('local') && $this->isDevelopmentHost($request->getHost());
    }

    /** Determine whether a host is a loopback or development name. */
    public function isDevelopmentHost(string $host): bool
    {
        $host = strtolower($host);

        if (in_array($host, self::LOOPBACK_HOSTS, true)) {
            return true;
        }

        return array_any(self::DEVELOPMENT_SUFFIXES, fn (string $suffix): bool => str_ends_with($host, $suffix));
    }
}
