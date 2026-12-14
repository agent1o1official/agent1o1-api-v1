<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources\Concerns;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The HTTP side of a model list: one way to send a key (the same three
 * styles `AiProviderKeyChecker` uses) and a hard cap on pages followed.
 * Gemini's key goes in its `x-goog-api-key` header rather than `?key=`, so
 * it can never end up in a logged URL or an exception message.
 */
trait BuildsProviderRequests
{
    /**
     * @param  'bearer'|'anthropic'|'gemini'|'api-key'|'none'  $auth
     */
    protected function request(string $auth, ?string $key): PendingRequest
    {
        $request = Http::acceptJson()->timeout(config()->integer('model_discovery.http_timeout', 20));

        if (blank($key)) {
            return $request;
        }

        return match ($auth) {
            'anthropic' => $request->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01']),
            'gemini' => $request->withHeaders(['x-goog-api-key' => $key]),
            'api-key' => $request->withHeaders(['api-key' => $key]),
            'none' => $request,
            default => $request->withToken($key),
        };
    }

    protected function maxPages(): int
    {
        return max(1, config()->integer('model_discovery.max_pages', 50));
    }
}
