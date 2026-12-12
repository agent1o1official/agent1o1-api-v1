<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\DeliveryStatus;
use App\Jobs\Notifications\DeliverToChannel;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Models\Notifications\NotificationRoute;
use App\Notifications\AppNotification;
use App\Services\Notifications\ChannelPayloads;
use App\Services\Notifications\DeliveryGate;

/** Queue a workspace notification for each active channel a rule sends it to, once per channel. */
final readonly class RouteToChannels
{
    public function __construct(
        private ChannelPayloads $payloads,
        private DeliveryGate $gate,
    ) {}

    /** Record a pending delivery per channel and queue it; get how many were queued. */
    public function handle(AppNotification $notification): int
    {
        if ($notification->workspaceId === null) {
            return 0;
        }

        $channels = NotificationRoute::query()
            ->where('workspace_id', $notification->workspaceId)
            ->covering($notification->type)
            ->with('channel')
            ->get()
            ->filter(fn (NotificationRoute $route): bool => $route->allowsSeverity($notification->severity()) && $route->channel?->is_active === true)
            ->map(fn (NotificationRoute $route): ?NotificationChannel => $route->channel)
            ->filter()
            ->unique('id');

        $queued = 0;

        foreach ($channels as $channel) {
            if (! $this->gate->allows($notification, "channel:{$channel->id}")) {
                continue;
            }

            $delivery = NotificationDelivery::query()->create([
                'workspace_id' => $notification->workspaceId,
                'notification_channel_id' => $channel->id,
                'event_key' => $notification->type->value,
                'status' => DeliveryStatus::Pending,
                'payload' => $this->payloads->build(
                    $channel->type,
                    $notification->type->value,
                    $notification->type->definition()->category->value,
                    $notification->severity()->value,
                    $notification->workspaceId,
                    $notification->title,
                    $notification->body,
                    $notification->actionUrl(),
                    $notification->data,
                ),
            ]);

            dispatch(new DeliverToChannel($delivery->id))->afterCommit();
            $queued++;
        }

        return $queued;
    }
}
