<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\Notifications\NotificationGrouping;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\Cache;

/** Stop a notification reaching the same place twice: once per idempotency key, once per group window. */
final class DeliveryGate
{
    /** Determine whether the notification may go to the destination now. */
    public function allows(AppNotification $notification, string $destination): bool
    {
        $idempotencyKey = $notification->idempotencyKey();

        if ($idempotencyKey !== null && ! Cache::add("notifications:gate:once:{$idempotencyKey}:{$destination}", true, now()->addDay())) {
            return false;
        }

        $groupKey = $notification->groupKey();
        $grouping = $notification->type->definition()->grouping;

        return $groupKey === null || ! $grouping instanceof NotificationGrouping
            || Cache::add("notifications:gate:group:{$groupKey}:{$destination}", true, now()->addMinutes($grouping->windowMinutes));
    }
}
