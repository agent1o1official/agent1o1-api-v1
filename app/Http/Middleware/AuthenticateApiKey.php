<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\ApiKeyAbility;
use App\Models\Auth\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign public API calls in with a workspace API key, optionally checking one ability.
 *
 * Use as api-key, or api-key:workflows:read to also require that ability.
 */
final class AuthenticateApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $apiKey = $request->attributes->get('api_key');

        if (! $apiKey instanceof ApiKey) {
            $apiKey = $this->authenticate($request);
        }

        abort_if($ability !== null && ! $apiKey->hasAbility(ApiKeyAbility::from($ability)), 403, 'This API key is missing the required ability.');

        return $next($request);
    }

    /** Find the key the request carries, and share it with the rest of the request. */
    private function authenticate(Request $request): ApiKey
    {
        $plainTextKey = $request->bearerToken();

        abort_if($plainTextKey === null, 401, 'Missing API key.');
        abort_if(str_starts_with($plainTextKey, ApiKey::PREFIX) && ! ApiKey::hasValidChecksum($plainTextKey), 401, 'Invalid API key.');

        $apiKey = ApiKey::query()->with('workspace')->where('hashed_key', ApiKey::hash($plainTextKey))->first();

        abort_if($apiKey === null, 401, 'Invalid API key.');
        abort_if($apiKey->getRelationValue('workspace') === null, 401, 'Invalid API key.');
        abort_if($apiKey->isExpired(), 401, 'This API key has expired.');
        abort_if($apiKey->workspace->isSuspended(), 403, 'This workspace has been suspended.');

        if ($apiKey->last_used_at === null || $apiKey->last_used_at->lt(now()->subMinutes(5))) {
            $apiKey->forceFill(['last_used_at' => now()])->save();
        }

        $request->attributes->set('api_key', $apiKey);
        $request->attributes->set('workspace', $apiKey->workspace);
        Context::add('api_key_name', $apiKey->name);

        return $apiKey;
    }
}
