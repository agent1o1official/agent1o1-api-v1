<?php

declare(strict_types=1);

namespace Tests\Fakes;

use RuntimeException;
use Stripe\HttpClient\ClientInterface;

/** Answer Stripe API calls with canned JSON, fail any other call so no test reaches Stripe, and remember what was asked. */
final class FakeStripeHttpClient implements ClientInterface
{
    /** @var list<array{method: string, url: string, params: array<string, mixed>}> */
    public array $requests = [];

    /**
     * @param  array<string, array<string, mixed>>  $responses  Keyed by "METHOD path", such as "POST /v1/customers".
     */
    public function __construct(
        private array $responses = [],
    ) {}

    /**
     * Answer one request.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $params
     *
     * @return array{string, int, array<string, string>}
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $key = strtoupper((string) $method).' '.parse_url((string) $absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => strtoupper((string) $method), 'url' => (string) $absUrl, 'params' => $params];

        if (! array_key_exists($key, $this->responses)) {
            throw new RuntimeException("Unexpected Stripe call: {$key}");
        }

        return [(string) json_encode($this->responses[$key]), 200, []];
    }
}
