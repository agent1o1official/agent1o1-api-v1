<?php

declare(strict_types=1);

namespace App\Services\Notifications;

/** Keep channel URLs out of the delivery errors people can read, since a URL can be the channel's secret. */
final class DeliveryErrors
{
    /** Replace every URL in an error message. */
    public static function scrub(string $message): string
    {
        return preg_replace('~https?://[^\s"\'<>]+~i', '[redacted]', $message) ?? '';
    }
}
