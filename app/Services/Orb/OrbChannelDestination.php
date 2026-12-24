<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Actions\Orb\ReceiveMessage;
use App\Actions\Runtime\StopSessions;
use App\Contracts\Channels\ChannelDestination;
use App\Contracts\Channels\StopsReplies;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Data\Orb\IncomingMessage;
use App\Enums\Billing\Feature;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Enums\Orb\ThreadKind;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Models\Orb\Rule;
use App\Models\Orb\Thread;
use App\Services\Channels\ChannelFiles;
use App\Services\Channels\ChannelOutbox;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Decisions\Decisions;
use App\Services\Orb\Delivery\ChannelCards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;

/** Orb as where channel messages go: a linked member's message becomes an IncomingMessage, answered back in the same conversation, and a card's button or typed answer decides it. */
final readonly class OrbChannelDestination implements ChannelDestination, StopsReplies
{
    private const int RECENT_SENDS = 50;

    public function __construct(
        private ReceiveMessage $receive,
        private ChannelOutbox $outbox,
        private Decisions $decisions,
        private ChannelFiles $files,
        private StopSessions $stopSessions,
    ) {}

    /** Get the key accounts and conversations name it by. */
    public function key(): string
    {
        return OrbHost::KEY;
    }

    /** Stop the member's Orb replies in the chats this conversation feeds: their main chat and any that answer here. */
    public function stop(ChannelConversation $conversation): bool
    {
        $user = $conversation->identity?->user;

        if (! $user instanceof User) {
            return false;
        }

        $sessions = Thread::query()->where('workspace_id', $conversation->workspace_id)->where('user_id', $user->id)->whereNotNull('runtime_session_id')
            ->where(fn (Builder $query): Builder => $query->where('kind', ThreadKind::Main)->orWhere('reply_to_conversation_id', $conversation->id))
            ->pluck('runtime_session_id')->all();

        return $this->stopSessions->handle(Cast::strings($sessions)) > 0;
    }

    /** Take a message, telling a sender who isn't a linked member how to link. */
    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void
    {
        $user = $conversation->identity?->user;

        if (! $user instanceof User) {
            $this->outbox->send($conversation, new OutgoingMessage('Link your account first: in the app, open Settings → Channels, get a code, and send "link CODE" here.'), "orb-unlinked:{$message->id}");

            return;
        }

        $refusal = $conversation->account->kind === ChannelKind::Sms ? $this->smsRefusal($conversation, $user) : null;

        if ($refusal !== null) {
            $this->outbox->send($conversation, new OutgoingMessage($refusal), "orb-sms-refused:{$message->id}");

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

    /** Get why a member can't text Orb now: the plan doesn't include it, or they reached today's limit; null when they can. */
    private function smsRefusal(ChannelConversation $conversation, User $user): ?string
    {
        if (! ($conversation->workspace->currentPlan()?->hasFeature(Feature::AssistantSms) ?? false)) {
            return 'Texting Orb isn\'t part of this workspace\'s plan. Use the app, or ask an admin to upgrade.';
        }

        $allowed = RateLimiter::attempt("orb-sms:{$conversation->workspace_id}:{$user->id}:".now()->toDateString(), config()->integer('channels.sms.orb_daily_messages', 50), fn (): bool => true, 86400);

        return $allowed ? null : 'You\'ve reached today\'s limit for texting Orb. Carry on in the app, or text again tomorrow.';
    }

    /** Decide a card when the message is a press of its button, or a typed "allow", "always allow" or "decline" for the latest card waiting that was sent here; get whether it was. */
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
            : $this->latestShown($conversation, $user);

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

        $choice = $pressed[0] ?? $typed;

        try {
            $decided = $this->decisions->decide($approval, $user, $choice !== ChannelCards::DECLINE, remember: $choice === ChannelCards::ALWAYS, channel: $conversation->account->kind->value);
            $reply = match (true) {
                $choice === ChannelCards::DECLINE => "Declined: {$approval->title}",
                $decided['rule'] instanceof Rule => "Allowed, and Orb won't ask next time: {$approval->title}",
                default => trim("Allowed once: {$approval->title}\n{$decided['rule_error']}"),
            };
        } catch (ApprovalClosed) {
            $reply = "That decision was already made: {$approval->title}";
        }

        $this->outbox->send($conversation, new OutgoingMessage($reply), "orb-decided:{$message->id}");

        return true;
    }

    /** Get the newest decision still waiting whose card was sent into this conversation, so a typed answer never decides one the member didn't see here. */
    private function latestShown(ChannelConversation $conversation, User $user): ?Approval
    {
        $ids = ChannelMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Outbound)
            ->where('status', '!=', ChannelMessageStatus::Failed)
            ->where('idempotency_key', 'like', 'out:orb:%')
            ->latest()
            ->latest('id')
            ->limit(self::RECENT_SENDS)
            ->get()
            ->map(fn (ChannelMessage $sent): ?string => ChannelCards::parseButton(Cast::string(data_get($sent->payload, 'buttons.0.id')))[1] ?? null)
            ->filter()
            ->values()
            ->all();

        return $ids === [] ? null : $this->decisions->for($conversation->workspace, $user)->pending()->whereKey($ids)->latest('requested_at')->first();
    }
}
