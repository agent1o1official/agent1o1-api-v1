<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;

/**
 * Tie a social sign-in's one-time code to the browser that started it.
 *
 * Without this, someone could finish a sign-in as themselves and have another
 * person's browser swap the code, signing them in to the wrong account.
 */
final class SocialSignInState
{
    public const string COOKIE = 'oauth_state';

    public const int MINUTES = 10;

    /** Remember which state the code came back with. */
    public function bind(string $code, string $state): void
    {
        Cache::put($this->key($code), hash('sha256', $state), now()->addMinutes(self::MINUTES));
    }

    /** Determine whether the browser holds the state the code was made for. */
    public function matches(string $code, ?string $state): bool
    {
        $expected = Cache::get($this->key($code));

        return is_string($expected) && $state !== null && hash_equals($expected, hash('sha256', $state));
    }

    /** Get the cache key a code's state is kept under. */
    private function key(string $code): string
    {
        return 'social-sign-in-state:'.hash('sha256', $code);
    }
}
