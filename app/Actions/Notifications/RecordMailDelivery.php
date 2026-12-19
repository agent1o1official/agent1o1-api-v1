<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\DeliveryStatus;
use App\Models\Auth\User;
use App\Models\Notifications\MailDelivery;
use App\Notifications\AppNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Record whether a notification email went, once per email however many times the queue tries it. */
final readonly class RecordMailDelivery
{
    /** Record the attempt and get the email's record. */
    public function handle(object $notifiable, Notification $notification, DeliveryStatus $status, ?string $error = null): MailDelivery
    {
        $delivery = MailDelivery::query()->firstOrNew([
            'notification_id' => (string) $notification->id,
            'recipient' => $this->maskedRecipient($notifiable, $notification),
        ]);

        $delivery->fill([
            'workspace_id' => $notification instanceof AppNotification ? $notification->workspaceId : null,
            'user_id' => $notifiable instanceof User ? $notifiable->id : null,
            'event_key' => $notification instanceof AppNotification ? $notification->type->value : Str::snake(class_basename($notification)),
            'status' => $status,
            'attempts' => $delivery->exists ? $delivery->attempts + 1 : 1,
            'error' => $error === null ? null : Str::limit($error, 480),
            'delivered_at' => $status === DeliveryStatus::Delivered ? now() : null,
        ])->save();

        return $delivery;
    }

    /** Get the addresses the email went to, each masked to its first letter and domain. */
    private function maskedRecipient(object $notifiable, Notification $notification): string
    {
        $route = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('mail', $notification) : null;
        $addresses = is_array($route) ? array_map(fn (mixed $value, int|string $key): string => is_string($key) ? $key : (is_string($value) ? $value : ''), $route, array_keys($route)) : [is_string($route) ? $route : ''];

        return Str::limit(implode(', ', array_map($this->mask(...), array_filter($addresses, filled(...)))) ?: 'unknown', 250);
    }

    /** Mask one address. */
    private function mask(string $address): string
    {
        [$local, $domain] = array_pad(explode('@', $address, 2), 2, '');

        return Str::substr($local, 0, 1).'***@'.$domain;
    }
}
