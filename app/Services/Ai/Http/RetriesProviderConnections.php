<?php

declare(strict_types=1);

namespace App\Services\Ai\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Retry a request to an AI provider when the connection couldn't be made or dropped before any answer came back.
 *
 * Nothing was received then, so no partial reply is repeated; an answer the
 * provider did give (an error, a rate limit) is left to the usual failover.
 * Requests to anything but an AI provider are never retried, so workflow
 * steps keep their single try.
 */
final class RetriesProviderConnections
{
    public const int MAX_RETRIES = 2;

    /** The providers' own hosts, for those configured without a url. */
    private const array KNOWN_HOSTS = [
        'api.openai.com',
        'api.anthropic.com',
        'generativelanguage.googleapis.com',
        'api.x.ai',
        'api.groq.com',
        'api.mistral.ai',
        'api.deepseek.com',
        'openrouter.ai',
    ];

    /** Get the Guzzle middleware. */
    public static function middleware(): callable
    {
        return Middleware::retry(
            fn (int $retries, RequestInterface $request, ?ResponseInterface $response, mixed $exception): bool => self::shouldRetry($retries, $request, $exception instanceof Throwable ? $exception : null),
            self::delayMilliseconds(...),
        );
    }

    /** Determine whether to try again: a provider's host, no answer yet, retries left. */
    public static function shouldRetry(int $retries, RequestInterface $request, ?Throwable $exception): bool
    {
        return $retries < self::MAX_RETRIES && $exception instanceof ConnectException && self::isProviderHost($request->getUri()->getHost());
    }

    /** Get how long to wait: half a second, then a second and a half. */
    public static function delayMilliseconds(int $retries): int
    {
        return 500 * (3 ** max(0, $retries - 1));
    }

    /** Determine whether a host belongs to an AI provider, built in or configured. */
    private static function isProviderHost(string $host): bool
    {
        if ($host === '') {
            return false;
        }

        $configured = [];

        foreach ((array) config('ai.providers') as $provider) {
            $url = is_array($provider) ? ($provider['url'] ?? null) : null;
            $configuredHost = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

            if (is_string($configuredHost) && $configuredHost !== '') {
                $configured[] = strtolower($configuredHost);
            }
        }

        return in_array(strtolower($host), [...$configured, ...self::KNOWN_HOSTS], true);
    }
}
