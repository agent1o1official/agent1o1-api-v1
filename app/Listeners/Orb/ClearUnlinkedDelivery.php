<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Events\Channels\ChannelIdentityUnlinked;
use App\Models\Channels\ChannelConversation;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Thread;

/** When a member is unlinked from a chat, stop Orb choosing it for what it sends them. */
final readonly class ClearUnlinkedDelivery
{
    /**
     * Handle the event.
     */
    public function handle(ChannelIdentityUnlinked $event): void
    {
        $conversationIds = ChannelConversation::query()->where('identity_id', $event->identity->id)->pluck('id')->all();

        if ($conversationIds === []) {
            return;
        }

        Thread::query()->where('user_id', $event->userId)->whereIn('reply_to_conversation_id', $conversationIds)->update(['reply_to_conversation_id' => null]);

        foreach (OrbSettings::query()->where('user_id', $event->userId)->whereNotNull('delivery_routes')->get() as $settings) {
            $routes = array_filter($settings->delivery_routes ?? [], fn (mixed $chosen): bool => ! in_array($chosen, $conversationIds, true));

            $settings->update(['delivery_routes' => $routes === [] ? null : $routes]);
        }
    }
}
