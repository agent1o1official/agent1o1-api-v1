<?php

declare(strict_types=1);

namespace App\Events\Notifications;

use App\Concerns\BroadcastsReliably;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Tell someone's open apps a notification arrived or changed, so the bell updates. */
final class InboxChanged implements ShouldBroadcast
{
    use BroadcastsReliably;
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $userId,
        public readonly string $notificationId,
    ) {}

    /**
     * Get the user's private channel.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("App.Models.User.{$this->userId}")];
    }

    /** Get the event's name on the channel. */
    public function broadcastAs(): string
    {
        return 'notification.changed';
    }
}
