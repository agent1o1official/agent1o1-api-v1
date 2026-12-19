<?php

declare(strict_types=1);

namespace App\Services\Channels;

use Illuminate\Support\Str;

/**
 * Tell whether an email really came from the address in its From line.
 *
 * Only what the receiving server added on top counts, as a sender can write any header further down. A pass for another
 * domain proves nothing, so the domain that passed must be the From one, or a parent or subdomain of it.
 * Authentication-Results counts only from the server named in channels.email.authserv_id; without it, Received-SPF alone does.
 */
final readonly class SenderProof
{
    /**
     * Determine whether the sender is proven by DMARC, DKIM or SPF.
     *
     * @param  list<array{name: string, value: string}>  $headers  in the order they stand in the mail, the newest on top
     */
    public function isProven(string $from, array $headers): bool
    {
        $domain = Str::lower(Str::afterLast($from, '@'));

        if ($domain === '' || ! str_contains($from, '@')) {
            return false;
        }

        return $this->passedResults($this->topmost($headers, 'authentication-results'), $domain) || $this->passedSpf($this->topmost($headers, 'received-spf'), $domain);
    }

    /** Determine whether the receiving server's own results prove the domain. */
    private function passedResults(string $results, string $domain): bool
    {
        $server = config('channels.email.authserv_id');

        if (! is_string($server) || trim($server) === '' || trim(Str::before($results, ';')) !== Str::lower(trim($server))) {
            return false;
        }

        if (preg_match('/\bdmarc=pass\b/', $results) === 1) {
            return true;
        }

        preg_match_all('/\bdkim=pass\b[^;]*?\bheader\.(?:d|i)=@?([a-z0-9.-]+)/', $results, $signers);
        preg_match('/\bspf=pass\b[^;]*?\bsmtp\.mailfrom=(?:[^@\s;]*@)?([a-z0-9.-]+)/', $results, $envelope);

        return array_any([...$signers[1], $envelope[1] ?? ''], fn (string $proven): bool => $this->isSameDomain($proven, $domain));
    }

    /** Determine whether Received-SPF passed for the domain. */
    private function passedSpf(string $spf, string $domain): bool
    {
        return str_starts_with($spf, 'pass')
            && preg_match('/envelope-from=["<]?(?:[^@\s;"]*@)?([a-z0-9.-]+)/', $spf, $envelope) === 1
            && $this->isSameDomain($envelope[1], $domain);
    }

    /** Determine whether one domain is the other, or a subdomain of it. */
    private function isSameDomain(string $proven, string $domain): bool
    {
        $proven = rtrim($proven, '.');

        return str_contains($proven, '.') && ($proven === $domain || str_ends_with($domain, ".{$proven}") || str_ends_with($proven, ".{$domain}"));
    }

    /**
     * Get the topmost header of a name, lower-cased.
     *
     * @param  list<array{name: string, value: string}>  $headers
     */
    private function topmost(array $headers, string $name): string
    {
        foreach ($headers as $header) {
            if (Str::lower($header['name']) === $name) {
                return trim(Str::lower($header['value']));
            }
        }

        return '';
    }
}
