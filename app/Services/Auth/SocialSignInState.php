<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;

/**
 * Tie a social sign-in's one-time code to the app that started it, as PKCE does, without cookies.
 *
 * Without this, someone could finish a sign-in as themselves and have another
 * person's browser swap the code, signing them in to the wrong account.
 */
final class SocialSignInState
{
    /** Remember which challenge the code was made for. */
    public function bind(string $code, string $challenge): void
    {
        Cache::put($this->key($code), $challenge, now()->addMinutes(10));
    }

    /** Determine whether the verifier is the one behind the code's challenge. */
    public function matches(string $code, string $verifier): bool
    {
        $challenge = Cache::get($this->key($code));

        return is_string($challenge) && hash_equals($challenge, self::challengeFor($verifier));
    }

    /** Get the S256 challenge of a verifier: its SHA-256 hash in unpadded base64url. */
    public static function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** Get the cache key a code's challenge is kept under. */
    private function key(string $code): string
    {
        return 'social-sign-in-challenge:'.hash('sha256', $code);
    }
}
