<?php

declare(strict_types=1);

namespace App\Services\Admin\Models;

use App\Services\Integrations\Nodes\Cast;

/** Check where an operator endpoint may point: https, no credentials in the URL, and never a private or reserved address unless that host is allowlisted. */
class EndpointUrlGuard
{
    /** Get what is wrong with a URL, or null when it may be used. */
    public function problem(string $url): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return 'Enter a full URL, such as https://llm.example.com/v1.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Put the key in the API key field, not in the URL.';
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $allowlisted = in_array($host, array_map(strtolower(...), Cast::strings(config()->array('super_admin_security.endpoints.private_hosts', []))), true);
        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'https' && ($scheme !== 'http' || ! $allowlisted && ! app()->environment(['local', 'testing']))) {
            return 'The URL must use https.';
        }

        if ($allowlisted) {
            return null;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolve($host) ?: []);

        if ($addresses === []) {
            return "The host [{$host}] does not resolve.";
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return "The host [{$host}] points at a private or reserved address. If that is intended, add it to SUPER_ADMIN_ENDPOINT_PRIVATE_HOSTS.";
            }
        }

        return null;
    }

    /**
     * Look a host up.
     *
     * @return list<string>|false
     */
    protected function resolve(string $host): array|false
    {
        return gethostbynamel($host);
    }
}
