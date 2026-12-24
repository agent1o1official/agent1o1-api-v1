<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Lock an account after repeated failed sign-ins, for longer each time.
 *
 * Keys are a hash of the email, so no cache holds a plain address, and failures
 * count for unknown emails too, so a lock never reveals whether an account exists.
 */
final class LoginThrottle
{
    /**
     * Stop here if the account is locked.
     *
     * @throws TooManyRequestsHttpException
     */
    public function assertNotLocked(string $email): void
    {
        $lockedUntil = Cache::get($this->key('locked', $email));

        if (! is_int($lockedUntil)) {
            return;
        }

        $seconds = max(1, $lockedUntil - now()->getTimestamp());

        throw new TooManyRequestsHttpException($seconds, 'Too many failed sign-in attempts. Try again in '.$this->humanize($seconds).'.');
    }

    /** Count a failed sign-in, and get the seconds the account is now locked for, if it was. */
    public function recordFailure(string $email): ?int
    {
        // Counting reads then writes, so parallel failures take turns or some would be lost.
        $lock = Cache::lock($this->lockKey($email), 10);
        $lock->block(5);

        try {
            return $this->count($email);
        } finally {
            $lock->release();
        }
    }

    /** Get the key of the lock that failures for an email are counted under. */
    public function lockKey(string $email): string
    {
        return $this->key('counting', $email);
    }

    /** Add a failure to the count, and lock the account once there are too many. */
    private function count(string $email): ?int
    {
        $attempts = Cache::integer($this->key('attempts', $email), 0) + 1;

        Cache::put($this->key('attempts', $email), $attempts, now()->addMinutes(config()->integer('auth.lockout.attempt_window_minutes')));

        if ($attempts < config()->integer('auth.lockout.max_attempts')) {
            return null;
        }

        return $this->lock($email);
    }

    /** Forget the failures after a successful sign-in. */
    public function clear(string $email): void
    {
        Cache::forget($this->key('attempts', $email));
        Cache::forget($this->key('locked', $email));
    }

    /** Lock the account for the next step of the backoff. */
    private function lock(string $email): int
    {
        $priorLockouts = Cache::integer($this->key('lockouts', $email), 0);

        Cache::put($this->key('lockouts', $email), $priorLockouts + 1, now()->addHours(config()->integer('auth.lockout.escalation_window_hours')));

        /** @var list<int> $backoff */
        $backoff = config()->array('auth.lockout.backoff');
        $seconds = $backoff[min($priorLockouts, count($backoff) - 1)] * 60;

        Cache::put($this->key('locked', $email), now()->getTimestamp() + $seconds, now()->addSeconds($seconds));
        Cache::forget($this->key('attempts', $email));

        return $seconds;
    }

    /** Say a wait in seconds or minutes. */
    private function humanize(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.' '.str('second')->plural($seconds);
        }

        $minutes = (int) ceil($seconds / 60);

        return $minutes.' '.str('minute')->plural($minutes);
    }

    /** Get the cache key for one kind of counter. */
    private function key(string $kind, string $email): string
    {
        return "auth-throttle:{$kind}:".hash('sha256', mb_strtolower(trim($email)));
    }
}
