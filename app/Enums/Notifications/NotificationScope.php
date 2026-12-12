<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

/** Whether a notification's settings are per workspace or for the whole account. */
enum NotificationScope: string
{
    case Workspace = 'workspace';
    case Account = 'account';
}
