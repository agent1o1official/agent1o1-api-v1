<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Actions\Orb\ReceiveMessage;
use App\Contracts\Channels\ChannelDestination;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Data\Orb\IncomingMessage;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelFiles;
use App\Services\Channels\ChannelOutbox;
use App\Services\Orb\Decisions\Decisions;
use App\Services\Orb\Delivery\ChannelCards;

/** Orb as where channel messages go: a linked member's message becomes an IncomingMessage, answered back in the same conversation, and a card's button or typed answer decides it. */
final readonly class OrbChannelDestination implements ChannelDestination
{
    public function __construct(
        private ReceiveMessage $receive,
        private ChannelOutbox $outbox,
        private Decisions $decisions,
        private ChannelFiles $files,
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

        if ($this->decide($conversation, $message, $inbound, $user)) {
            return;
        }

        $files = $this->files->collect($conversation, $inbound, $user);
        $text = $files->text($inbound->text, namesFiles: false);

        if ($text === '' && $files->files === []) {
            return;
        }

        try {
            $this->receive->handle(new IncomingMessage($user, $conversation->workspace, $text, [...$inbound->attachments, ...array_keys($files->files)], source: $conversation->account->kind->value, replyTo: $conversation->id));
        } catch (OrbUnavailable|InsufficientCredits $exception) {
            $this->outbox->send($conversation, new OutgoingMessage($exception->getMessage()), "orb-refused:{$message->id}");
        }
    }

    /** Decide a card when the message is a press of its button, or a typed "allow" or "decline" for the latest card waiting; get whether it was. */
    private function decide(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound, User $user): bool
    {
        $pressed = ChannelCards::parseButton($inbound->buttonId);
        $typed = $pressed === null && $inbound->buttonId === null ? ChannelCards::parseReply($inbound->text) : null;

        if ($pressed === null && $typed === null) {
            return false;
        }

        $workspace = $conversation->workspace;
        $approval = $pressed !== null
            ? Approval::query()->find($pressed[1])
            : $this->decisions->for($workspace, $user)->pending()->latest('requested_at')->first();

        if (! $approval instanceof Approval) {
            if ($pressed === null) {
                return false;
            }

            $this->outbox->send($conversation, new OutgoingMessage('That decision is no longer there.'), "orb-decided:{$message->id}");

            return true;
        }

        if (! $this->decisions->belongsTo($approval, $workspace, $user)) {
            $this->outbox->send($conversation, new OutgoingMessage('That decision isn\'t yours to make.'), "orb-decided:{$message->id}");

            return true;
        }

        $allow = ($pressed[0] ?? $typed) === ChannelCards::ALLOW;

        try {
            $this->decisions->decide($approval, $user, $allow, channel: $conversation->account->kind->value);
            $reply = ($allow ? 'Allowed once: ' : 'Declined: ').$approval->title;
        } catch (ApprovalClosed) {
            $reply = "That decision was already made: {$approval->title}";
        }

        $this->outbox->send($conversation, new OutgoingMessage($reply), "orb-decided:{$message->id}");

        return true;
    }
}
