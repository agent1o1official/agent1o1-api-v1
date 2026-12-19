<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

/** How urgent a notification is. */
enum NotificationSeverity: string
{
    case Critical = 'critical';
    case Warning = 'warning';
    case Info = 'info';
    case Success = 'success';

    /** Get its rank: critical 3, warning 2, info and success 1. */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 3,
            self::Warning => 2,
            self::Info, self::Success => 1,
        };
    }

    /** Get the colour it is shown in. */
    public function color(): string
    {
        return match ($this) {
            self::Critical => '#E11D48',
            self::Warning => '#D97706',
            self::Info => '#2563EB',
            self::Success => '#059669',
        };
    }
}
