<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\Auth\AuthEvent;
use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell an account owner something security-related happened to their account; always sent. */
final class SecurityAlert extends AppNotification
{
    public function __construct(
        public readonly AuthEvent $event,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
    ) {
        $lines = array_filter([
            "{$event->label()} on your ".config()->string('app.name').' account.',
            'When: '.now()->toDayDateTimeString().' UTC',
            $ipAddress === null ? null : "IP address: {$ipAddress}",
            $userAgent === null ? null : "Device: {$userAgent}",
            $event->remediation(),
        ]);

        parent::__construct(
            type: NotificationType::SecurityAlert,
            title: "{$event->label()} - ".config()->string('app.name'),
            body: implode("\n", $lines),
            data: array_filter(['auth_event' => $event->value, 'ip_address' => $ipAddress, 'user_agent' => $userAgent]),
        );
    }
}
