<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\Caller;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\User;
use App\Notifications\Auth\SecurityAlert;

/** Write an entry to the security log, and alert the owner when the event calls for it. */
final readonly class RecordAuthEvent
{
    /**
     * Record the event with the caller's address and device.
     *
     * Pass alertOwner false when the owner is plainly the one acting, such as a sign-up linking its own social account.
     *
     * @param  array<string, mixed>  $context
     */
    public function handle(AuthEvent $event, ?User $user = null, ?string $email = null, array $context = [], bool $alertOwner = true): AuthEventLog
    {
        $caller = Caller::current();

        $log = AuthEventLog::query()->create([
            'user_id' => $user?->getKey(),
            'email' => $email ?? $user?->email,
            'event' => $event,
            'ip_address' => $caller->ipAddress,
            'user_agent' => $caller->userAgent,
            'context' => $context === [] ? null : $context,
        ]);

        if ($alertOwner && $user instanceof User && $event->notifiesUser()) {
            $user->notify(new SecurityAlert($event, $caller->ipAddress, $caller->userAgent));
        }

        return $log;
    }
}
