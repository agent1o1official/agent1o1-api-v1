<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Data\Channels\OutgoingMessage;
use App\Enums\Orb\MessageRole;
use App\Events\Orb\MessageCreated;
use App\Events\Orb\MessageUpdated;
use App\Models\Channels\ChannelConversation;
use App\Models\Orb\Message;
use App\Services\Channels\ChannelOutbox;

/**
 * Everything Orb sends a member goes out here: live to their apps, and for Orb's own messages also back to the messaging service they last wrote from.
 */
final readonly class Delivery
{
    public function __construct(private ChannelOutbox $outbox) {}

    /** Show a changed message, such as a decided card, in the member's apps. */
    public function update(Message $message): void
    {
        event(new MessageUpdated($message));
    }

    /** Deliver a message. */
    public function send(Message $message): void
    {
        event(new MessageCreated($message));

        $conversation = $message->role === MessageRole::Orb ? $message->thread->replyTo : null;

        if ($conversation instanceof ChannelConversation && trim($message->content) !== '') {
            $this->outbox->send($conversation, new OutgoingMessage($message->content), "orb:{$message->id}");
        }
    }
}
