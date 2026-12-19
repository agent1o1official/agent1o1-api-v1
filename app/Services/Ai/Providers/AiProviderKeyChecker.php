<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Data\Ai\KeyCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Check an AI provider key with an authenticated request that only a working key passes.
 *
 * How each provider is asked is set in config/byok.php under check.
 */
final readonly class AiProviderKeyChecker
{
    public function __construct(
        private AiProviderSettings $settings,
    ) {}

    /** Check a key; a rate-limited key still counts as working. */
    public function check(string $provider, string $apiKey): KeyCheck
    {
        $label = $this->settings->label($provider);
        $url = config("byok.providers.{$provider}.check.url");
        $auth = config("byok.providers.{$provider}.check.auth");

        if (! is_string($url) || ! is_string($auth)) {
            return new KeyCheck(false, true, "{$label} keys aren't supported.");
        }

        try {
            $response = $this->request($auth, $apiKey)->get($url, $auth === 'query' ? ['key' => $apiKey] : []);
        } catch (ConnectionException) {
            return new KeyCheck(false, false, "Couldn't reach {$label}. We'll check the key again shortly.");
        }

        if (in_array($response->status(), [401, 403], true) || ($auth === 'query' && $response->status() === 400)) {
            return new KeyCheck(false, true, "{$label} rejected this key. Check it was copied in full and hasn't been revoked.");
        }

        if ($response->successful() || $response->status() === 429) {
            return new KeyCheck(true, false, $response->status() === 429 ? "Key works, but {$label} is rate-limiting it right now." : "Connected to {$label}.");
        }

        return new KeyCheck(false, false, "{$label} didn't respond as expected (HTTP {$response->status()}). We'll check the key again shortly.");
    }

    /** Start a request sending the key the way the provider expects. */
    private function request(string $auth, string $apiKey): PendingRequest
    {
        $request = Http::acceptJson()->timeout(10);

        return match ($auth) {
            'anthropic' => $request->withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01']),
            'query' => $request,
            default => $request->withToken($apiKey),
        };
    }
}
