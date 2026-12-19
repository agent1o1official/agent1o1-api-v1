<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Auth\Events\Verified;

/** Mark a user's email as verified. */
final readonly class VerifyEmail
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
        private UsagePeriods $usagePeriods,
    ) {}

    /** Mark the email verified, and give the owner's free workspace its credits; an already verified email is left alone. */
    public function handle(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->markEmailAsVerified();

        $this->recordAuthEvent->handle(AuthEvent::EmailVerified, $user);

        event(new Verified($user));

        Workspace::query()->where('owner_id', $user->id)->each(fn (Workspace $workspace): UsagePeriod => $this->usagePeriods->sync($workspace));
    }
}
