<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

/** Where one post to a notification channel, or one notification email, stands. */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
}
