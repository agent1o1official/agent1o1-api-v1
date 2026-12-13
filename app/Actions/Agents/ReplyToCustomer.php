<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Data\Channels\OutgoingMessage;
use App\Models\Agents\AgentConversation;
use App\Models\Channels\ChannelConversation;
use App\Services\Channels\ChannelOutbox;

/** Send a reply to the customer of an agent conversation, on the channel conversation they wrote in; one reply per key. */
final readonly class ReplyToCustomer
{
    public function __construct(private ChannelOutbox $outbox) {}

    /** Send it, getting whether there was a customer to send it to. */
    public function handle(AgentConversation $conversation, string $text, string $key): bool
    {
        $channel = $conversation->channelConversation;

        if (! $channel instanceof ChannelConversation || trim($text) === '') {
            return false;
        }

        $this->outbox->send($channel, new OutgoingMessage($text), $key);

        return true;
    }
}
