<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SignedIn;
use App\Models\Auth\User;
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
    ) {}

    /**
     * Sign in the user the code was made for; the code works once.
     *
     * @throws ValidationException
     */
    public function handle(string $code): SignedIn
    {
        $userId = Cache::get(OneTimeCodeGrant::cacheKey($code));
        $user = is_string($userId) ? User::query()->find($userId) : null;

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'This sign-in link has expired. Please try again.']);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        $signedIn = new SignedIn($user, $this->tokens->forCode($code));

        $this->recordLogin->handle($user);

        return $signedIn;
    }
}
