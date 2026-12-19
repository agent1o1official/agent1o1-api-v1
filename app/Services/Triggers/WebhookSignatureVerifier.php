<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Enums\Triggers\WebhookAuthentication;
use App\Models\Triggers\Trigger;
use Illuminate\Http\Request;

/**
 * Check that a webhook request is genuine.
 *
 * A trigger from a provider preset uses that provider's scheme; one from a
 * webhook node uses its chosen authentication; any other is open unless a
 * secret is set. Signatures are checked against the raw body, never the
 * decoded payload, since providers sign exact bytes.
 */
final class WebhookSignatureVerifier
{
    private const int TIMESTAMP_TOLERANCE_SECONDS = 300;

    /** Determine whether the request passes the trigger's check. */
    public function verify(Trigger $trigger, Request $request, string $rawBody): bool
    {
        $scheme = $trigger->preset()?->signatureScheme;
        $secret = $trigger->signing_secret ?? '';
        $authentication = WebhookAuthentication::tryFrom(is_string($trigger->config['authentication'] ?? null) ? $trigger->config['authentication'] : '');

        if ($scheme === null && $authentication instanceof WebhookAuthentication) {
            return match ($authentication) {
                WebhookAuthentication::None => true,
                WebhookAuthentication::HeaderToken => $secret !== '' && $this->verifyHeaderToken($trigger, $request, $secret),
                WebhookAuthentication::Signature => $secret !== '' && $this->verifyGeneric($request, $rawBody, $secret),
            };
        }

        if ($secret === '') {
            return $scheme === null;
        }

        return match ($scheme ?? 'generic') {
            'generic' => $this->verifyGeneric($request, $rawBody, $secret),
            'github' => $this->verifyHmacHeader($request->header('X-Hub-Signature-256'), 'sha256='.hash_hmac('sha256', $rawBody, $secret)),
            'stripe' => $this->verifyStripe($request, $rawBody, $secret),
            'slack' => $this->verifySlack($request, $rawBody, $secret),
            default => false,
        };
    }

    /** Determine whether a rejection should speak of a token rather than a signature. */
    public function usesHeaderToken(Trigger $trigger): bool
    {
        return $trigger->preset_key === null && ($trigger->config['authentication'] ?? null) === WebhookAuthentication::HeaderToken->value;
    }

    /** Check the secret sent as-is in a header, in constant time. */
    private function verifyHeaderToken(Trigger $trigger, Request $request, string $secret): bool
    {
        $header = $trigger->config['header_name'] ?? null;
        $token = $request->header(is_string($header) && $header !== '' ? $header : WebhookAuthentication::DEFAULT_HEADER);

        return is_string($token) && $token !== '' && hash_equals($secret, $token);
    }

    /** Check the generic X-Signature-256 HMAC of the raw body. */
    private function verifyGeneric(Request $request, string $rawBody, string $secret): bool
    {
        return $this->verifyHmacHeader($request->header('X-Signature-256'), 'sha256='.hash_hmac('sha256', $rawBody, $secret));
    }

    /** Compare a signature header with the expected value. */
    private function verifyHmacHeader(mixed $signature, string $expected): bool
    {
        return is_string($signature) && $signature !== '' && hash_equals($expected, $signature);
    }

    /** Check Stripe's signature of timestamp and body, refusing an old timestamp. */
    private function verifyStripe(Request $request, string $rawBody, string $secret): bool
    {
        $parts = [];

        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);

            if ($key !== null && $value !== null) {
                $parts[$key][] = $value;
            }
        }

        $timestamp = $parts['t'][0] ?? null;

        if ($timestamp === null || $this->isStale((int) $timestamp)) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

        return array_any($parts['v1'] ?? [], fn (string $signature): bool => hash_equals($expected, $signature));
    }

    /** Check Slack's signature of version, timestamp and body, refusing an old timestamp. */
    private function verifySlack(Request $request, string $rawBody, string $secret): bool
    {
        $timestamp = (string) $request->header('X-Slack-Request-Timestamp');

        if ($timestamp === '' || $this->isStale((int) $timestamp)) {
            return false;
        }

        return $this->verifyHmacHeader($request->header('X-Slack-Signature'), 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$rawBody}", $secret));
    }

    /** Determine whether a signed timestamp is too old to accept. */
    private function isStale(int $timestamp): bool
    {
        return abs(time() - $timestamp) > self::TIMESTAMP_TOLERANCE_SECONDS;
    }
}
