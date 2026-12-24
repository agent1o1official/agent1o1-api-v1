<?php

declare(strict_types=1);

namespace App\Services\Integrations\Options;

use App\Contracts\Integrations\OptionsSource;
use App\Exceptions\Integrations\ConnectorFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** An options source that reads an app's API with the connected account's token. */
abstract class HttpOptionsSource implements OptionsSource
{
    protected const int TIMEOUT_SECONDS = 15;

    /** Get the app's name, for messages. */
    abstract protected function appName(): string;

    /** Start a request with the account's token. */
    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withToken($query->token ?? '')->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    /**
     * Get a JSON answer, or fail with a message people can act on.
     *
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     */
    protected function getJson(NodeOptionsQuery $query, string $url, array $params = []): array
    {
        try {
            $response = $this->http($query)->get($url, array_filter($params, fn (mixed $value): bool => $value !== null));
        } catch (ConnectionException) {
            throw new ConnectorFailed("Couldn't reach {$this->appName()}. Try again in a moment.");
        }

        $this->ensureSuccessful($response, $url);

        $body = $response->json();
        $answer = [];

        foreach (is_array($body) ? $body : [] as $key => $value) {
            $answer[(string) $key] = $value;
        }

        return $answer;
    }

    /**
     * Fail when the app refused, with a message for the reason.
     *
     * @throws ConnectorFailed
     */
    protected function ensureSuccessful(Response $response, string $url): void
    {
        if ($response->successful()) {
            return;
        }

        $this->logFailure(['url' => $url, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

        throw new ConnectorFailed(match ($response->status()) {
            401 => "{$this->appName()} rejected the connected account. Reconnect it in Apps.",
            403 => "The connected {$this->appName()} account doesn't have access to this list.",
            404 => "{$this->appName()} couldn't find that item. Check the fields above.",
            429 => "{$this->appName()} is rate limiting requests. Try again in a moment.",
            default => "Couldn't load options from {$this->appName()} (HTTP {$response->status()}).",
        });
    }

    /**
     * Log a failed request for support, without showing its body to the user.
     *
     * @param  array<string, mixed>  $context
     */
    protected function logFailure(array $context): void
    {
        Log::warning('Node options request failed.', ['app' => $this->appName(), ...$context]);
    }

    /** Read a page-number cursor. */
    protected function intCursor(NodeOptionsQuery $query, int $first = 1): int
    {
        $cursor = $query->cursor;

        return $cursor !== null && ctype_digit($cursor) ? max($first, (int) $cursor) : $first;
    }
}
