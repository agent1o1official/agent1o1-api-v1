<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\ProviderUser;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\SocialAccount;
use App\Models\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Find or create the account behind a finished Google or GitHub sign-in.
 *
 * A known provider account signs its user in; otherwise the email is matched,
 * or a new account is made, and the provider account is linked to it.
 */
final readonly class SignInWithProvider
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Get the user to sign in; tokens are issued separately, through a one-time code.
     *
     * @throws ValidationException
     */
    public function handle(ProviderUser $providerUser): User
    {
        $user = DB::transaction(function () use ($providerUser): User {
            $socialAccount = SocialAccount::query()
                ->where('provider', $providerUser->provider)
                ->where('provider_id', $providerUser->id)
                ->first();

            $linkedUser = $socialAccount instanceof SocialAccount ? $socialAccount->user : null;

            return $linkedUser ?? $this->link($providerUser);
        });

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        return $user;
    }

    /** Link the provider account to the user with the same email, or to a new account. */
    private function link(ProviderUser $providerUser): User
    {
        $user = User::query()->where('email', User::normalizeEmail($providerUser->email))->first();
        $isNewAccount = $user === null;

        if ($user === null) {
            $user = User::query()->create([
                'name' => $providerUser->name,
                'email' => User::normalizeEmail($providerUser->email),
                'password' => Str::password(32),
            ]);

            $user->markEmailAsVerified();

            $this->recordAuthEvent->handle(AuthEvent::Registered, $user, context: ['provider' => $providerUser->provider]);
        }

        SocialAccount::query()->create([
            'user_id' => $user->getKey(),
            'provider' => $providerUser->provider,
            'provider_id' => $providerUser->id,
            'avatar' => $providerUser->avatar,
        ]);

        $this->recordAuthEvent->handle(
            AuthEvent::SocialAccountLinked,
            $user,
            context: ['provider' => $providerUser->provider],
            alertOwner: ! $isNewAccount,
        );

        return $user;
    }
}
