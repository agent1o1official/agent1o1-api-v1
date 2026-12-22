<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Auth\User;
use App\Notifications\Auth\ConfirmationCode;
use Illuminate\Support\Facades\Cache;

/** One-time emailed codes that stand in for the password of someone who never chose one. */
final class ConfirmationCodes
{
    /** Wrong codes one code answers before it is burned: six digits are only a million guesses. */
    private const int MAX_ATTEMPTS = 5;

    /** Email a new code, replacing any sent before. */
    public function send(User $user): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(10);

        Cache::put($this->key($user), ['hash' => hash('sha256', $code), 'attempts' => 0, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        $user->notify(new ConfirmationCode($code));
    }

    /** Use up the code if it is the one sent. */
    public function consume(User $user, string $code): bool
    {
        $lock = Cache::lock($this->key($user).':lock', 10);

        if ($lock->get() === false) {
            return false;
        }

        try {
            $sent = Cache::get($this->key($user));

            if (! is_array($sent) || ! is_string($sent['hash'] ?? null) || ! is_int($sent['attempts'] ?? null) || ! is_int($sent['expires_at'] ?? null)) {
                return false;
            }

            if (hash_equals($sent['hash'], hash('sha256', $code))) {
                Cache::forget($this->key($user));

                return true;
            }

            if ($sent['attempts'] + 1 >= self::MAX_ATTEMPTS) {
                Cache::forget($this->key($user));
            } else {
                Cache::put($this->key($user), [...$sent, 'attempts' => $sent['attempts'] + 1], now()->setTimestamp($sent['expires_at']));
            }

            return false;
        } finally {
            $lock->release();
        }
    }

    /** Get the cache key a user's code is kept under. */
    private function key(User $user): string
    {
        return 'auth-confirmation:'.$user->id;
    }
}
