<?php

declare(strict_types=1);

namespace App\Data\Notifications;

/**
 * How repeats of one event fold together.
 *
 * Within the window, a repeat about the same thing (the same value of $by in
 * the notification's data) bumps the count on the unread one instead of
 * adding another, and sends no more email. A null $by groups every repeat.
 */
final readonly class NotificationGrouping
{
    public function __construct(
        public ?string $by = null,
        public int $windowMinutes = 60,
    ) {}
}
