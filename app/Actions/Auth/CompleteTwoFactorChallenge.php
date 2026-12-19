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
     * Check the code and issue tokens.
     *
     * @throws ValidationException
     */
    public function handle(string $challengeToken, string $code): SignedIn
    {
        $challenge = Cache::get(self::cacheKey($challengeToken));

        if (! is_array($challenge) || ! is_string($challenge['user_id'] ?? null) || ! is_int($challenge['attempts'] ?? null) || ! is_int($challenge['expires_at'] ?? null)) {
            throw ValidationException::withMessages(['challenge_token' => 'This two-factor challenge has expired.']);
        }

        $user = User::query()->findOrFail($challenge['user_id']);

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
