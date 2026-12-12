<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\Caller;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Notifications\Auth\SecurityAlert;

/** Log a sign-in, and alert the owner when it comes from a new device. */
final readonly class RecordLogin
{
    public function __construct(
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Record the sign-in; the device the account was created on counts as known.
     */
    public function handle(User $user): void
    {
        $caller = Caller::current();

        $isKnownDevice = $user->authEvents()
            ->whereIn('event', [AuthEvent::LoggedIn, AuthEvent::Registered])
            ->where('ip_address', $caller->ipAddress)
            ->where('user_agent', $caller->userAgent)
            ->exists();

        $this->recordAuthEvent->handle(AuthEvent::LoggedIn, $user, context: ['new_device' => ! $isKnownDevice]);

        if (! $isKnownDevice) {
            $user->notify(new SecurityAlert(AuthEvent::LoggedIn, $caller->ipAddress, $caller->userAgent));
        }
    }
}
