<?php

declare(strict_types=1);

namespace App\Data\Notifications;

/** Where one person gets one kind of notification: the inbox, email, or both, and whether the email waits for their daily summary. */
final readonly class ResolvedPreference
{
    public function __construct(
        public bool $inApp,
        public bool $email,
        public bool $digest = false,
    ) {}
}
