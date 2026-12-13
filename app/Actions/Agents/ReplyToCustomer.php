<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Data\Channels\OutgoingMessage;
use App\Enums\Runtime\MessageRole;
use App\Models\Agents\AgentConversation;
use App\Models\Channels\ChannelConversation;
use App\Services\Channels\ChannelOutbox;

/** Send a reply to the customer of an agent conversation, on the channel conversation they wrote in; one reply per key. */
final readonly class ReplyToCustomer
{
    public function __construct(private ChannelOutbox $outbox) {}

    /** Send a person's own reply during a handoff, and keep it in the agent's conversation so it knows what was said when it takes over again. */
    public function asPerson(AgentConversation $conversation, string $text, string $key): bool
    {
        $sent = $this->handle($conversation, $text, $key);

        if ($sent) {
            $conversation->runtimeSession?->messages()->create(['role' => MessageRole::Assistant, 'content' => $text]);
            $conversation->forceFill(['last_message_at' => now()])->save();
        }

        return $sent;
    }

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
