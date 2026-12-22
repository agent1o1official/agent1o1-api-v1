<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\ProviderUser;
use App\Enums\Auth\AuthEvent;
use App\Events\Auth\AccountReclaimed;
use App\Models\Auth\ApiKey;
use App\Models\Auth\SocialAccount;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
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
        private RevokeTokens $revokeTokens,
        private VerifyEmail $verifyEmail,
    ) {}

    /**
     * Get the user to sign in; tokens are issued separately, through a one-time code.
     *
     * @throws ValidationException
     */
    public function handle(ProviderUser $providerUser): User
    {
        try {
            $user = $this->resolve($providerUser);
        } catch (UniqueConstraintViolationException) {
            // A parallel sign-up won the address or provider account, so look it up again.
            $user = $this->resolve($providerUser);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended. Contact support.']);
        }

        return $user;
    }

    /** Find the provider account's user, or link it to one, in one transaction. */
    private function resolve(ProviderUser $providerUser): User
    {
        return DB::transaction(function () use ($providerUser): User {
            $socialAccount = SocialAccount::query()
                ->where('provider', $providerUser->provider)
                ->where('provider_id', $providerUser->id)
                ->first();

            $linkedUser = $socialAccount instanceof SocialAccount ? $socialAccount->user : null;

            return $linkedUser ?? $this->link($providerUser);
        });
    }

    /**
     * Link the provider account to the user with the same email, or to a new account.
     *
     * @throws ValidationException
     */
    private function link(ProviderUser $providerUser): User
    {
        $email = User::normalizeEmail($providerUser->email);

        // GitHub can answer without an address, which would match every other account made that way.
        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'The provider did not share an email address.']);
        }

        // An address the provider has not checked could be anyone's, including another account's.
        if (! $providerUser->emailVerified) {
            throw ValidationException::withMessages(['email' => 'The provider has not verified this email address.']);
        }

        $user = User::query()->where('email', $email)->first();
        $isNewAccount = $user === null;

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            $this->reclaim($user);
        }

        if ($user === null) {
            $user = User::query()->create([
                'name' => $providerUser->name,
                'email' => $email,
                'password' => Str::password(32),
            ]);

            $user->forceFill(['has_password' => false])->save();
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

    /**
     * Hand an account nobody proved they own to the mailbox's owner.
     *
     * Whoever signed it up may not own the address, so their password, sessions, second factor, API keys and invitations stop working.
     */
    private function reclaim(User $user): void
    {
        $user->forceFill([
            'password' => Str::password(32),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'pending_email' => null,
            'pending_email_requested_at' => null,
        ])->save();
        // Saved apart, as setting a password marks it as one the owner chose.
        $user->forceFill(['has_password' => false])->save();

        $this->revokeTokens->handle($user);
        $this->closeBackDoors($user);
        event(new AccountReclaimed($user));
        $this->verifyEmail->handle($user);
    }

    /**
     * Stop the API keys and pending invitations of the account's workspaces working, keeping every record.
     *
     * The workspaces may be the real owner's own work, so nothing is deleted.
     */
    private function closeBackDoors(User $user): void
    {
        $owned = Workspace::query()->where('owner_id', $user->id)->pluck('id');
        $past = now()->subSecond();

        ApiKey::query()->whereIn('workspace_id', $owned)
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->update(['expires_at' => $past]);

        WorkspaceInvitation::query()->whereIn('workspace_id', $owned)->whereNull('accepted_at')->update(['expires_at' => $past]);
    }
}
