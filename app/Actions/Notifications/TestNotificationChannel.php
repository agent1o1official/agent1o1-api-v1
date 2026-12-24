<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\DeliveryStatus;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Services\Notifications\ChannelPayloads;

/** Send a test message to a channel now, and report how it went. */
final readonly class TestNotificationChannel
{
    public function __construct(
        private ChannelPayloads $payloads,
        private DeliverToChannel $deliverToChannel,
    ) {}

    /** Post the test and get the delivery with its outcome. */
    public function handle(NotificationChannel $channel): NotificationDelivery
    {
        $delivery = NotificationDelivery::query()->create([
            'workspace_id' => $channel->workspace_id,
            'notification_channel_id' => $channel->id,
            'event_key' => 'test',
            'status' => DeliveryStatus::Pending,
            'payload' => $this->payloads->build($channel->type, 'test', 'test', 'info', $channel->workspace_id, 'Test notification', 'This is a test notification from your workspace.', null, []),
        ]);

        $this->deliverToChannel->handle($delivery, isTest: true);

        return $delivery->refresh();
    }
}
