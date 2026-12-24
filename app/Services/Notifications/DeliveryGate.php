<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\Notifications\NotificationGrouping;
use App\Notifications\AppNotification;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Stop a notification reaching the same place twice: once per idempotency key, once per group window.
 *
 * The notification that holds a claim may pass again, so a retry after its
 * worker died still sends: a rare repeat is better than a lost email.
 */
final class DeliveryGate
{
    /** Determine whether the notification may go to the destination now. */
    public function allows(AppNotification $notification, string $destination): bool
    {
        $idempotencyKey = $notification->idempotencyKey();
        if ($idempotencyKey !== null && ! $this->claim($notification, "notifications:gate:once:{$idempotencyKey}:{$destination}", now()->addDay())) {
            return false;
        }

        $groupKey = $notification->groupKey();
        $grouping = $notification->type->definition()->grouping;

        return $groupKey === null || ! $grouping instanceof NotificationGrouping
            || $this->claim($notification, "notifications:gate:group:{$groupKey}:{$destination}", now()->addMinutes($grouping->windowMinutes));
    }

    /** Give back what the notification claimed for the destination, so a retry after a failed send is not held back as a repeat. */
    public function release(AppNotification $notification, string $destination): void
    {
        $owner = $this->owner($notification);
        $keys = [];

        if ($notification->idempotencyKey() !== null) {
            $keys[] = "notifications:gate:once:{$notification->idempotencyKey()}:{$destination}";
        }

        if ($notification->groupKey() !== null) {
            $keys[] = "notifications:gate:group:{$notification->groupKey()}:{$destination}";
        }

        foreach ($keys as $key) {
            if (Cache::get($key) === $owner) {
                Cache::forget($key);
            }
        }
    }

    /** Claim the key, or find the notification already holds it; one without an id yet can't be told apart from a repeat. */
    private function claim(AppNotification $notification, string $key, DateTimeInterface $until): bool
    {
        return Cache::add($key, $this->owner($notification), $until)
            || ($notification->id !== null && Cache::get($key) === $notification->id);
    }

    /** Get who holds a claim: the notification itself, so only it can give the claim back. */
    private function owner(AppNotification $notification): string
    {
        return $notification->id ?? spl_object_hash($notification);
    }
}
