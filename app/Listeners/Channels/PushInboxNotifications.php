<?php

declare(strict_types=1);

namespace App\Listeners\Channels;

use App\Data\Channels\PushMessage;
use App\Models\Auth\User;
use App\Notifications\AppNotification;
use App\Services\Channels\Push\PushSender;
use App\Services\Notifications\InboxChannel;
use Illuminate\Notifications\Events\NotificationSent;

/** Push a notification to the member's devices once it lands in their inbox, opening where its action points. */
final readonly class PushInboxNotifications
{
    public function __construct(private PushSender $push) {}

    /** Handle the event. */
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== InboxChannel::class || ! $event->notifiable instanceof User || ! $event->notification instanceof AppNotification) {
            return;
        }

        $notification = $event->notification;

        $this->push->toUser($event->notifiable, new PushMessage(
            $notification->title,
            $notification->body,
            $notification->type->actionPath($notification->workspaceId, $notification->data),
            ['type' => $notification->type->value],
        ));
    }
}
