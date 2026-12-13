<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Actions\Orb\ReceiveMessage;
use App\Contracts\Channels\ChannelDestination;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Data\Orb\IncomingMessage;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelOutbox;

/** Orb as where channel messages go: a linked member's message becomes an IncomingMessage, answered back in the same conversation. */
final readonly class OrbChannelDestination implements ChannelDestination
{
    public function __construct(
        private ReceiveMessage $receive,
        private ChannelOutbox $outbox,
    ) {}

    /** Get the key accounts and conversations name it by. */
    public function key(): string
    {
        return OrbHost::KEY;
    }

    /** Take a message, telling a sender who isn't a linked member how to link. */
    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void
    {
        $user = $conversation->identity?->user;

        if (! $user instanceof User) {
            $this->outbox->send($conversation, new OutgoingMessage('Link your account first: in the app, open Settings → Channels, get a code, and send "link CODE" here.'), "orb-unlinked:{$message->id}");

            return;
        }

        if ($inbound->text === '') {
            return;
        }

        try {
            $this->receive->handle(new IncomingMessage($user, $conversation->workspace, $inbound->text, source: $conversation->account->kind->value, replyTo: $conversation->id));
        } catch (OrbUnavailable|InsufficientCredits $exception) {
            $this->outbox->send($conversation, new OutgoingMessage($exception->getMessage()), "orb-refused:{$message->id}");
        }
    }
}
