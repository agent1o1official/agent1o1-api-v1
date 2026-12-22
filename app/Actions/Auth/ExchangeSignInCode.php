<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SignedIn;
use App\Data\Auth\TwoFactorChallenge;
use App\Models\Auth\User;
use App\Services\Auth\SocialSignInState;
use App\Services\Auth\Tokens\OneTimeCodeGrant;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Swap the code a social sign-in handed the frontend for tokens. */
final readonly class ExchangeSignInCode
{
    public function __construct(
        private TokenIssuer $tokens,
        private RecordLogin $recordLogin,
        private SocialSignInState $signInState,
        private StartTwoFactorChallenge $startTwoFactorChallenge,
    ) {}

    /**
     * Sign in the user the code was made for, or start their two-factor challenge; the code works once, for whoever holds the verifier of the sign-in that made it.
     *
     * @throws ValidationException
     */
    public function handle(string $code, string $codeVerifier): SignedIn|TwoFactorChallenge
    {
        $userId = Cache::get(OneTimeCodeGrant::cacheKey($code));
        $user = is_string($userId) ? User::query()->find($userId) : null;

        if ($user === null || ! $this->signInState->matches($code, $codeVerifier)) {
            throw ValidationException::withMessages(['code' => 'This sign-in link has expired. Please try again.']);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            // Adding is atomic, so two exchanges of one code can't both start a challenge.
            if (! Cache::add(OneTimeCodeGrant::cacheKey($code).':challenged', true, now()->addMinutes(2))) {
                throw ValidationException::withMessages(['code' => 'This sign-in link has expired. Please try again.']);
            }

            Cache::forget(OneTimeCodeGrant::cacheKey($code));

            return $this->startTwoFactorChallenge->handle($user);
        }

        $signedIn = new SignedIn($user, $this->tokens->forCode($code));

        $this->recordLogin->handle($user);

        return $signedIn;
    }
}
