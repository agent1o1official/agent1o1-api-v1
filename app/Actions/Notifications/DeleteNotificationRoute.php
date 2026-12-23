<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\NotificationRoute;

/** Delete a rule that sends alerts to a channel. */
final readonly class DeleteNotificationRoute
{
    /** Delete it. */
    public function handle(NotificationRoute $route): void
    {
        $route->delete();
    }
}
