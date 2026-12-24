<?php

declare(strict_types=1);

namespace App\Services\Http;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Send HTTP requests to URLs people typed in, without reaching our own network.
 *
 * The host must resolve only to public addresses; the request is pinned to
 * those addresses, so a DNS answer can't change between the check and the
 * call, and redirects are not followed.
 */
final readonly class SafeHttp
{
    public const int MAX_REDIRECTS = 5;

    public const int MAX_RESPONSE_BYTES = 10 * 1024 * 1024;

    /** Headers kept when a redirect leaves the first site; anything else, such as an API key, is dropped. */
    private const array CROSS_ORIGIN_HEADERS = ['accept', 'accept-language', 'content-type', 'user-agent'];

    private const array BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '64:ff9b:1::/48', '100::/64', '2001::/23', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @var Closure(string): list<string> */
    private Closure $resolver;

    /**
     * @param  ?Closure(string): list<string>  $resolver  Look up a host's addresses; DNS by default.
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? $this->dns(...);
    }

    /**
     * Get why the URL is refused, or null when it may be called.
     */
    public function problemWith(string $url): ?string
    {
        try {
            $this->resolve($url);

            return null;
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Get the public addresses of a host someone typed in, to connect to it over another protocol than HTTP.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when the host can't be resolved, or points to a private or reserved address
     */
    public function publicAddresses(string $host): array
    {
        $host = strtolower(trim($host, " \t\r\n[]"));
        $resolved = $this->resolve('https://'.(str_contains($host, ':') ? "[{$host}]" : $host));

        if ($resolved['host'] !== $host) {
            throw new InvalidArgumentException('That is not a valid host name.');
        }

        return $resolved['ips'];
    }

    /**
     * POST JSON to a URL.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     *
     * @throws InvalidArgumentException
     */
    public function postJson(string $url, array $payload, array $headers = [], int $timeoutSeconds = 10): Response
    {
        return $this->pinned($url, $headers, $timeoutSeconds)->post($url, $payload);
    }

    /**
     * GET a URL, such as a file to download.
     *
     * @param  array<string, string>  $headers
     *
     * @throws InvalidArgumentException
     */
    public function get(string $url, array $headers = [], int $timeoutSeconds = 10): Response
    {
        return $this->pinned($url, $headers, $timeoutSeconds)->get($url);
    }

    /**
     * Send a request to a URL someone typed in, following redirects only to addresses that pass the same checks.
     *
     * Each hop is checked and pinned before connecting, credentials don't follow a
     * redirect to another site, and the answer is capped at MAX_RESPONSE_BYTES.
     *
     * @param  array<string, string>  $headers
     * @param  ?array<string, mixed>  $json  sent as the JSON body; null sends none
     * @param  array<string, mixed>  $query  added to the first request only
     *
     * @throws InvalidArgumentException when an address is refused, there are too many redirects or the answer is too large
     * @throws ConnectionException when the address can't be reached
     */
    public function send(string $method, string $url, array $headers = [], ?array $json = null, array $query = [], int $timeoutSeconds = 30, int $retries = 0): Response
    {
        $method = strtoupper($method);

        for ($hop = 0; ; $hop++) {
            $request = $this->pinned($url, $headers, $timeoutSeconds)->withOptions($this->capped());

            if ($hop === 0 && $query !== []) {
                $request = $request->withQueryParameters($query);
            }

            if ($retries > 0) {
                $request = $request->retry($retries, 250, fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && ($exception->response->serverError() || in_array($exception->response->status(), [408, 429], true))), throw: false);
            }

            $response = $request->send($method, $url, $json === null ? [] : ['json' => $json]);
            $location = $response->header('Location');

            if (! $response->redirect() || $location === '') {
                return $response;
            }

            if ($hop >= self::MAX_REDIRECTS) {
                throw new InvalidArgumentException('The address redirected too many times.');
            }

            $next = $this->redirectTarget($url, $location);

            if ($this->origin($url) !== $this->origin($next)) {
                $headers = array_filter($headers, fn (string $name): bool => in_array(strtolower($name), self::CROSS_ORIGIN_HEADERS, true), ARRAY_FILTER_USE_KEY);
            }

            if ($response->status() === 303 || (in_array($response->status(), [301, 302], true) && ! in_array($method, ['GET', 'HEAD'], true))) {
                $method = $method === 'HEAD' ? 'HEAD' : 'GET';
                $json = null;
            }

            $url = $next;
        }
    }

    /**
     * Download a URL into a file, such as a video to upload elsewhere, stopping once it passes the size limit.
     *
     * @throws InvalidArgumentException
     */
    public function download(string $url, string $path, int $timeoutSeconds = 60, int $maxBytes = self::MAX_RESPONSE_BYTES): Response
    {
        return $this->pinned($url, [], $timeoutSeconds)->withOptions($this->capped($maxBytes))->sink($path)->get($url);
    }

    /**
     * Start a request that can only reach the addresses checked for the URL, and never follows redirects.
     *
     * @param  array<string, string>  $headers
     *
     * @throws InvalidArgumentException
     */
    private function pinned(string $url, array $headers, int $timeoutSeconds): PendingRequest
    {
        ['host' => $host, 'port' => $port, 'ips' => $ips] = $this->resolve($url);

        $pin = array_map(fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $ips);

        return Http::withHeaders($headers)
            ->timeout($timeoutSeconds)
            ->connectTimeout(min($timeoutSeconds, 5))
            ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:".implode(',', $pin)]]]);
    }

    /**
     * Get the options that stop reading an answer once it is larger than the limit.
     *
     * @return array<string, mixed>
     */
    private function capped(int $maxBytes = self::MAX_RESPONSE_BYTES): array
    {
        return [
            'on_headers' => function (ResponseInterface $response) use ($maxBytes): void {
                if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                    throw new InvalidArgumentException('The answer is too large.');
                }
            },
            'progress' => function (int $downloadTotal, int $downloaded) use ($maxBytes): void {
                if ($downloaded > $maxBytes) {
                    throw new InvalidArgumentException('The answer is too large.');
                }
            },
        ];
    }

    /** Get the absolute address a Location header points to. */
    private function redirectTarget(string $requestUrl, string $location): string
    {
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }

        $base = parse_url($requestUrl);
        $scheme = is_array($base) && isset($base['scheme']) ? $base['scheme'] : 'https';
        $host = is_array($base) && isset($base['host']) ? $base['host'] : '';
        $port = is_array($base) && isset($base['port']) ? ':'.$base['port'] : '';
        $path = is_array($base) && isset($base['path']) ? $base['path'] : '/';

        return match (true) {
            str_starts_with($location, '//') => $scheme.':'.$location,
            str_starts_with($location, '/') => "{$scheme}://{$host}{$port}{$location}",
            default => "{$scheme}://{$host}{$port}".substr($path, 0, (int) strrpos($path, '/') + 1).$location,
        };
    }

    /** Get a URL's scheme, host and port, to tell whether a redirect leaves the site. */
    private function origin(string $url): string
    {
        $parts = parse_url($url);
        $scheme = strtolower(is_array($parts) && isset($parts['scheme']) ? $parts['scheme'] : '');
        $host = strtolower(is_array($parts) && isset($parts['host']) ? $parts['host'] : '');
        $port = is_array($parts) && isset($parts['port']) ? $parts['port'] : ($scheme === 'https' ? 443 : 80);

        return "{$scheme}://{$host}:{$port}";
    }

    /**
     * Check the URL and get its host, port and public addresses.
     *
     * @return array{host: string, port: int, ips: list<string>}
     *
     * @throws InvalidArgumentException
     */
    private function resolve(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException('Only http and https URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Credentials in the URL are not allowed.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);

        if ($ips === []) {
            throw new InvalidArgumentException("The host \"{$host}\" could not be resolved.");
        }

        foreach ($ips as $ip) {
            if ($this->isBlocked($ip)) {
                throw new InvalidArgumentException('The URL points to a private or reserved address.');
            }
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), 'ips' => $ips];
    }

    /**
     * Whether the address, or the IPv4 address an IPv6 one carries, is private or reserved.
     */
    private function isBlocked(string $ip): bool
    {
        if (IpUtils::checkIp($ip, self::BLOCKED_RANGES)) {
            return true;
        }

        $embedded = $this->embeddedIpv4($ip);

        return $embedded !== null && IpUtils::checkIp($embedded, self::BLOCKED_RANGES);
    }

    /**
     * Get the IPv4 address inside a mapped, compatible, NAT64 or 6to4 IPv6 address.
     */
    private function embeddedIpv4(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return null;
        }

        $bytes = inet_pton($ip);

        if ($bytes === false || strlen($bytes) !== 16) {
            return null;
        }

        $ipv4 = match (true) {
            str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff"), str_starts_with($bytes, str_repeat("\0", 12)) => substr($bytes, 12, 4),
            str_starts_with($bytes, "\0\x64\xff\x9b".str_repeat("\0", 8)) => substr($bytes, 12, 4),
            str_starts_with($bytes, "\x20\x02") => substr($bytes, 2, 4),
            default => null,
        };

        if ($ipv4 === null) {
            return null;
        }

        $address = inet_ntop($ipv4);

        return $address === false ? null : $address;
    }

    /**
     * Look up a host's IPv4 and IPv6 addresses.
     *
     * @return list<string>
     */
    private function dns(string $host): array
    {
        $records = dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        $ips = [];

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }
}
