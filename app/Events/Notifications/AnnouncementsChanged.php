<?php

declare(strict_types=1);

namespace App\Events\Notifications;

use App\Concerns\BroadcastsReliably;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tell every open app that an announcement went live, changed or ended, so it fetches its announcements again.
 *
 * It carries nothing: whether someone sees a banner is decided by their own request, not by what is pushed.
 */
final class AnnouncementsChanged implements ShouldBroadcast
{
    use BroadcastsReliably;
    use Dispatchable, InteractsWithSockets;

    /** The channel every signed-in member listens on. */
    public const string CHANNEL = 'announcements';

    /**
     * Get the shared announcements channel.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::CHANNEL)];
    }

    /** Get the event's name on the channel. */
    public function broadcastAs(): string
    {
        return 'announcements.changed';
    }

    /**
     * Get the data to broadcast: none.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
