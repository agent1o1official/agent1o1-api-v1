<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\Notification;

/** Send a notification to people, each once, by their own settings, and to the workspace's channels. */
final readonly class SendNotification
{
    public function __construct(
        private RouteToChannels $routeToChannels,
    ) {}

    /**
     * Send to every distinct recipient.
     *
     * @param  iterable<int, ?User>  $recipients
     */
    public function handle(iterable $recipients, AppNotification $notification): void
    {
        $unique = collect($recipients)->filter()->unique(fn (User $user): string => $user->id)->values();

        if ($unique->isNotEmpty()) {
            Notification::send($unique, $notification);
        }

        $this->routeToChannels->handle($notification);
    }
}
