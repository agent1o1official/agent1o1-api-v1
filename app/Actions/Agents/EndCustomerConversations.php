<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Models\Agents\AgentConversation;
use App\Models\Channels\ChannelConversation;

/** End the conversations a customer has in a channel, so their next message starts a new one. */
final readonly class EndCustomerConversations
{
    /** End them, getting whether it could; one a person has taken over stays open until they hand it back. */
    public function handle(ChannelConversation $channel): bool
    {
        $conversations = AgentConversation::query()->where('channel_conversation_id', $channel->id);

        if ((clone $conversations)->whereNotNull('handed_off_at')->exists()) {
            return false;
        }

        $conversations->whereNull('ended_at')->update(['ended_at' => now()]);

        return true;
    }
}
