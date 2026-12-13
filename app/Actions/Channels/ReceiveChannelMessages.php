<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Data\Channels\InboundMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Jobs\Channels\RouteInboundMessageJob;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;

/** Log the messages a webhook carried, once per provider event, and route each on the queue. */
final readonly class ReceiveChannelMessages
{
    /**
     * Receive them, counting the new ones.
     *
     * @param  list<InboundMessage>  $messages
     */
    public function handle(ChannelAccount $account, array $messages): int
    {
        if (! $account->isActive()) {
            return 0;
        }

        $received = 0;

        foreach ($messages as $inbound) {
            $logged = ChannelMessage::query()->firstOrCreate(
                ['idempotency_key' => "in:{$account->id}:{$inbound->eventId}"],
                [
                    'account_id' => $account->id,
                    'direction' => MessageDirection::Inbound,
                    'status' => ChannelMessageStatus::Received,
                    'external_message_id' => $inbound->externalMessageId,
                    'text' => $inbound->text,
                    'payload' => array_filter(['button_id' => $inbound->buttonId, 'from' => $inbound->externalUserId]),
                ],
            );

            if ($logged->wasRecentlyCreated) {
                $received++;
                dispatch(new RouteInboundMessageJob($logged->id, $inbound));
            }
        }

        return $received;
    }
}
