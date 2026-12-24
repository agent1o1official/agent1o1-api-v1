<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\ChannelDestination;
use App\Contracts\Channels\IdentifiesMembers;
use App\Contracts\Channels\ShowsActivity;
use App\Contracts\Channels\StartsAfresh;
use App\Contracts\Channels\StopsReplies;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelMessageStatus;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Take one inbound message: know its sender and thread, then hand it to the destination answering that thread.
 *
 * The destination is the conversation's own, else the account's, else (for a
 * sender linked to a member) the configured destination for members. A
 * message with none is kept as ignored.
 */
final readonly class ChannelInbox
{
    public function __construct(
        private ChannelDestinations $destinations,
        private ChannelLinkCodes $linkCodes,
        private PlatformEmail $platformEmail,
        private ChannelOutbox $outbox,
        private ChannelManager $channels,
    ) {}

    /** Route the message. */
    public function handle(ChannelMessage $message, InboundMessage $inbound): void
    {
        $account = $message->account;
        $vouched = $this->vouchedMember($account, $inbound);

        [$conversation, $destination] = DB::transaction(function () use ($account, $inbound, $message, $vouched): array {
            $identity = ChannelIdentity::query()->firstOrCreate(
                ['account_id' => $account->id, 'external_user_id' => $inbound->externalUserId],
                ['display_name' => $inbound->displayName, 'email' => $inbound->email, 'phone' => $inbound->phone],
            );

            if ($identity->user_id === null && ($member = $vouched ?? $this->platformEmail->memberFor($account, $inbound->email)) instanceof User) {
                $identity->forceFill(['user_id' => $member->id])->save();
            }

            $conversation = ChannelConversation::query()->firstOrCreate(
                ['account_id' => $account->id, 'thread_key' => $inbound->threadKey],
                ['workspace_id' => $account->workspace_id, 'identity_id' => $identity->id],
            );

            // The conversation keeps its first sender; everyone after is judged as themselves while their message is handled.
            $conversation->setRelation('identity', $identity);
            $destination = $this->destinationFor($conversation, $account, $identity);
            $conversation->forceFill([
                'context' => [...$conversation->context ?? [], ...$inbound->context],
                'last_inbound_at' => now(),
                'destination' => $conversation->destination ?? $destination?->key(),
                'destination_id' => $conversation->destination_id ?? ($conversation->destination === null ? $account->destination_id : null),
            ])->save();
            $message->forceFill(['conversation_id' => $conversation->id, 'status' => $destination instanceof ChannelDestination ? ChannelMessageStatus::Routed : ChannelMessageStatus::Ignored])->save();

            return [$conversation, $destination];
        });

        if ($inbound->buttonId === null && $conversation->identity instanceof ChannelIdentity && $this->linkCodes->intercept($conversation, $conversation->identity, $inbound->text)) {
            $message->forceFill(['status' => ChannelMessageStatus::Ignored])->save();

            return;
        }

        if (! $destination instanceof ChannelDestination) {
            return;
        }

        if ($inbound->buttonId === null && $this->answeredCommand($conversation, $destination, $message, $inbound->text)) {
            $message->forceFill(['status' => ChannelMessageStatus::Ignored])->save();

            return;
        }

        if ($inbound->buttonId === null) {
            $this->acknowledge($conversation, $inbound);
        }

        try {
            $destination->receive($conversation, $message, $inbound);
        } catch (Throwable $exception) {
            if (! $exception instanceof WorkspaceSuspended) {
                report($exception);
            }

            $message->forceFill(['status' => ChannelMessageStatus::Failed, 'error' => 'The destination could not take the message.'])->save();
        }
    }

    /** Pick the destination for a thread. */
    private function destinationFor(ChannelConversation $conversation, ChannelAccount $account, ChannelIdentity $identity): ?ChannelDestination
    {
        $key = $conversation->destination ?? $account->destination ?? ($identity->isLinked() ? config('channels.linked_destination') : null);

        return $this->destinations->find(is_string($key) ? $key : null);
    }

    /**
     * Answer "!stop", "!help" or "!link" (or the same with a slash, as Telegram writes them); false for any other message.
     *
     * Where a conversation can start afresh, "!new" does so (on WhatsApp,
     * which has no commands, plain "new" too), and "/start", which Telegram
     * sends when someone opens a bot, is greeted.
     */
    private function answeredCommand(ChannelConversation $conversation, ChannelDestination $destination, ChannelMessage $message, string $text): bool
    {
        $startsAfresh = $destination instanceof StartsAfresh;

        if ($startsAfresh && $conversation->account->kind === ChannelKind::WhatsApp && mb_strtolower(trim($text)) === 'new') {
            $text = '!new';
        }

        if (preg_match('/^\s*[!\/](?<command>'.($startsAfresh ? 'stop|help|link|new|start' : 'stop|help|link').')(?:@\w+)?\s*$/i', $text, $match) !== 1) {
            return false;
        }

        $reply = match (mb_strtolower($match['command'])) {
            'new' => $startsAfresh && $destination->startAfresh($conversation) ? 'Starting fresh. What would you like to ask?' : 'A person is helping you here, so this conversation stays open.',
            'start' => 'Hi! What would you like to ask? Send !new at any time to start a fresh conversation.',
            'stop' => $destination instanceof StopsReplies && $destination->stop($conversation) ? 'Stopped.' : 'Nothing is running right now.',
            'link' => $conversation->identity?->user_id !== null ? 'Your account is already linked here.' : 'To link your account: in the app, open Settings → Channels, get a code, and send "link CODE" here.',
            default => implode("\n", ['Commands:', ...($startsAfresh ? ['!new: start a fresh conversation'] : []), '!stop: stop the reply being written', '!link: how to link your account', '!help: this list']),
        };
        $this->outbox->send($conversation, new OutgoingMessage($reply), "command:{$message->id}");

        return true;
    }

    /**
     * Find the member a service vouches sent the message, asking it at most once a day per sender, and only while the sender isn't linked.
     */
    private function vouchedMember(ChannelAccount $account, InboundMessage $inbound): ?User
    {
        $driver = $this->channels->for($account->kind);

        if (! $driver instanceof IdentifiesMembers || $inbound->externalUserId === '' || ChannelIdentity::query()->where('account_id', $account->id)->where('external_user_id', $inbound->externalUserId)->whereNotNull('user_id')->exists()) {
            return null;
        }

        $userId = Cache::remember("channels:vouched:{$account->id}:".hash('sha256', $inbound->externalUserId), now()->addDay(), fn (): string => $driver->memberOf($account, $inbound)->id ?? '');

        return $userId !== '' ? User::query()->find($userId) : null;
    }

    /** Show the sender their message was picked up, where the service can; a failure here never stops the reply. */
    private function acknowledge(ChannelConversation $conversation, InboundMessage $inbound): void
    {
        $driver = $this->channels->for($conversation->account->kind);

        if ($driver instanceof ShowsActivity) {
            rescue(fn () => $driver->showPickedUp($conversation, $inbound));
        }
    }
}
