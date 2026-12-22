<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\TwoFactorChallenge;
use App\Models\Auth\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Hold a sign-in until its two-factor code arrives. */
final readonly class StartTwoFactorChallenge
{
    /** Keep the sign-in waiting for five minutes. */
    public function handle(User $user): TwoFactorChallenge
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
}
