<?php

declare(strict_types=1);

namespace App\Services\Http;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Send HTTP requests to URLs people typed in, without reaching our own network.
 *
 * The host must resolve only to public addresses; the request is pinned to
 * those addresses, so a DNS answer can't change between the check and the
 * call, and redirects are not followed.
 */
final readonly class SafeHttp
{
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
     * Download a URL into a file, such as a video to upload elsewhere.
     *
     * @throws InvalidArgumentException
     */
    public function download(string $url, string $path, int $timeoutSeconds = 60): Response
    {
        return $this->pinned($url, [], $timeoutSeconds)->sink($path)->get($url);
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
            if (IpUtils::checkIp($ip, self::BLOCKED_RANGES)) {
                throw new InvalidArgumentException('The URL points to a private or reserved address.');
            }
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), 'ips' => $ips];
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
