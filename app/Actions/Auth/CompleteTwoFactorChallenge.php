<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SignedIn;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\Tokens\TokenIssuer;
use App\Services\Auth\TwoFactor\TwoFactorAuthenticator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Finish a sign-in with a two-factor code. */
final readonly class CompleteTwoFactorChallenge
{
    /** Wrong codes one challenge answers before it is burned: six digits are only a million guesses. */
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private TwoFactorAuthenticator $authenticator,
        private TokenIssuer $tokens,
        private LoginThrottle $throttle,
        private RecordAuthEvent $recordAuthEvent,
        private RecordLogin $recordLogin,
    ) {}

    /** Get the cache key a challenge is kept under. */
    public static function cacheKey(string $token): string
    {
        return 'two-factor-challenge:'.hash('sha256', $token);
    }

    /**
     * Check the code and issue tokens, one code at a time for each account.
     *
     * @throws ValidationException
     * @throws TooManyRequestsHttpException
     */
    public function handle(string $challengeToken, string $code): SignedIn
    {
        $lock = Cache::lock(self::lockKey($this->challenge($challengeToken)['user_id']), 30);

        if ($lock->get() === false) {
            throw new TooManyRequestsHttpException(1, 'Another code is being checked. Try again in a moment.');
        }

        try {
            return $this->verify($challengeToken, $code);
        } finally {
            $lock->release();
        }
    }

    /** Get the cache key of the lock that keeps one account's codes from being checked side by side. */
    public static function lockKey(string $userId): string
    {
        return 'two-factor-verify:'.$userId;
    }

    /**
     * Get the waiting sign-in behind a challenge token.
     *
     * @return array{user_id: string, attempts: int, expires_at: int}
     *
     * @throws ValidationException
     */
    private function challenge(string $challengeToken): array
    {
        $challenge = Cache::get(self::cacheKey($challengeToken));

        if (! is_array($challenge) || ! is_string($challenge['user_id'] ?? null) || ! is_int($challenge['attempts'] ?? null) || ! is_int($challenge['expires_at'] ?? null)) {
            throw ValidationException::withMessages(['challenge_token' => 'This two-factor challenge has expired.']);
        }

        return ['user_id' => $challenge['user_id'], 'attempts' => $challenge['attempts'], 'expires_at' => $challenge['expires_at']];
    }

    /**
     * Check the code while the account's lock is held.
     *
     * @throws ValidationException
     * @throws TooManyRequestsHttpException
     */
    private function verify(string $challengeToken, string $code): SignedIn
    {
        $challenge = $this->challenge($challengeToken);
        $user = User::query()->findOrFail($challenge['user_id']);

        $this->throttle->assertNotLocked($user->email);

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        if (! $this->authenticator->verify($user, $code)) {
            $this->recordFailure($challengeToken, $user, $challenge['attempts'] + 1, $challenge['expires_at']);

            throw ValidationException::withMessages(['code' => 'The provided two-factor code is invalid.']);
        }

        Cache::forget(self::cacheKey($challengeToken));

        $this->throttle->clear($user->email);

        $signedIn = new SignedIn($user, $this->tokens->forUser($user));

        $this->recordLogin->handle($user);

        return $signedIn;
    }

    /**
     * Count a wrong code, and burn the challenge once there are too many.
     *
     * @throws ValidationException
     */
    private function recordFailure(string $challengeToken, User $user, int $attempts, int $expiresAt): void
    {
        $this->recordAuthEvent->handle(AuthEvent::TwoFactorChallengeFailed, $user, context: ['attempts' => $attempts]);

        // Wrong codes count against the account, or signing in again would start a fresh set of guesses.
        $lockedForSeconds = $this->throttle->recordFailure($user->email);

        if ($lockedForSeconds !== null) {
            $this->recordAuthEvent->handle(AuthEvent::AccountLocked, $user, context: ['locked_for_seconds' => $lockedForSeconds]);
        }

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::forget(self::cacheKey($challengeToken));

            throw ValidationException::withMessages(['challenge_token' => 'Too many incorrect codes. Sign in again to start a new challenge.']);
        }

        Cache::put(self::cacheKey($challengeToken), [
            'user_id' => $user->getKey(),
            'attempts' => $attempts,
            'expires_at' => $expiresAt,
        ], now()->setTimestamp($expiresAt));
    }
}
