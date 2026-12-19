<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SignedIn;
use App\Data\Auth\TwoFactorChallenge;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Sign a user in with their email and password. */
final readonly class LogIn
{
    public function __construct(
        private TokenIssuer $tokens,
        private LoginThrottle $throttle,
        private RecordAuthEvent $recordAuthEvent,
        private RecordLogin $recordLogin,
    ) {}

    /**
     * Check the password and issue tokens, or start a two-factor challenge.
     *
     * @throws ValidationException
     * @throws TooManyRequestsHttpException
     */
    public function handle(string $email, string $password): SignedIn|TwoFactorChallenge
    {
        $email = User::normalizeEmail($email);

        $this->throttle->assertNotLocked($email);

        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            $this->recordFailure($email, $user);

            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            return $this->startTwoFactorChallenge($user);
        }

        $this->throttle->clear($email);

        $signedIn = new SignedIn($user, $this->tokens->forPassword($email, $password));

        $this->recordLogin->handle($user);

        return $signedIn;
    }

    /** Keep the sign-in waiting for a two-factor code for five minutes. */
    private function startTwoFactorChallenge(User $user): TwoFactorChallenge
    {
        $token = Str::random(64);
        $expiresAt = now()->addMinutes(5);

        Cache::put(CompleteTwoFactorChallenge::cacheKey($token), [
            'user_id' => $user->getKey(),
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ], $expiresAt);

        return new TwoFactorChallenge($token);
    }

    /** Count the failure and log it, with the lockout it may have caused. */
    private function recordFailure(string $email, ?User $user): void
    {
        $lockedForSeconds = $this->throttle->recordFailure($email);

        $this->recordAuthEvent->handle(AuthEvent::LoginFailed, $user, $email);

        if ($lockedForSeconds !== null) {
            $this->recordAuthEvent->handle(AuthEvent::AccountLocked, $user, $email, ['locked_for_seconds' => $lockedForSeconds]);
        }
    }
}
