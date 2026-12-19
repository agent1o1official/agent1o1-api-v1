<?php

declare(strict_types=1);

namespace App\Services\Agents\ChatPages;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Ask Cloudflare Turnstile whether a visitor starting a chat is a person; passes everyone when no secret is set. */
final readonly class HumanCheck
{
    /** Determine whether the visitor passes. */
    public function passes(?string $token, ?string $ip): bool
    {
        $secret = config('channels.web.turnstile_secret');

        if (! is_string($secret) || $secret === '') {
            return true;
        }

        if ($token === null || $token === '') {
            return false;
        }

        try {
            return Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => $ip]))->json('success') === true;
        } catch (ConnectionException $exception) {
            report($exception);

            return false;
        }
    }
}
