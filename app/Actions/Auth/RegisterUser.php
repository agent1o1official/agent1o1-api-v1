<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\Registration;
use App\Data\Auth\SignedIn;
use App\Enums\Auth\AuthEvent;
use App\Exceptions\Billing\ReferralRefused;
use App\Models\Auth\User;
use App\Models\Billing\ReferralVisit;
use App\Services\Auth\Tokens\TokenIssuer;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Create an account, sign it in, and join it to the referral link it came from. */
final readonly class RegisterUser
{
    public function __construct(
        private TokenIssuer $tokens,
        private RecordAuthEvent $recordAuthEvent,
        private Referrals $referrals,
    ) {}

    /**
     * Create the account and its first tokens together.
     *
     * If the tokens can't be issued, no account is left behind to block a retry.
     *
     * @throws ValidationException
     */
    public function handle(Registration $registration): SignedIn
    {
        try {
            $signedIn = DB::transaction(function () use ($registration): SignedIn {
                $user = User::query()->create([
                    'name' => $registration->name,
                    'email' => User::normalizeEmail($registration->email),
                    'password' => $registration->password,
                ]);

                return new SignedIn($user, $this->tokens->forPassword($user->email, $registration->password));
            });
        } catch (UniqueConstraintViolationException) {
            // Another sign-up took the address after validation passed.
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }

        $this->recordAuthEvent->handle(AuthEvent::Registered, $signedIn->user);

        // The account already exists, so a mail outage must not fail the sign-up: the link can be sent again.
        rescue(fn () => event(new Registered($signedIn->user)));
        $this->claimReferral($signedIn->user, $registration);

        return $signedIn;
    }

    /** Join the account to the referral link it came from, with that visit's campaign; a link that doesn't count never stops the signup. */
    private function claimReferral(User $user, Registration $registration): void
    {
        if ($registration->referralCode === null) {
            return;
        }

        $visit = $registration->referralVisitorId === null ? null : ReferralVisit::query()
            ->whereHas('referralCode', fn (Builder $query): Builder => $query->where('code', Str::upper(trim($registration->referralCode))))
            ->where('visitor_id', $registration->referralVisitorId)->whereNull('claimed_by')->latest()->first();

        try {
            $this->referrals->claim($user, $registration->referralCode, $visit?->source() ?? [], $visit?->created_at);
            $visit?->update(['claimed_by' => $user->id]);
        } catch (ReferralRefused) {
            return;
        }
    }
}
