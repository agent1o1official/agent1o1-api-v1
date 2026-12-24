<?php

declare(strict_types=1);

namespace App\Services\Agents\ChatPages;

use App\Actions\Artifacts\StoreArtifact;
use App\Ai\Tools\Agents\AskUserTool;
use App\Data\Channels\InboundMessage;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Exceptions\Agents\ChatPageLimitReached;
use App\Exceptions\Agents\ChatPageUnavailable;
use App\Exceptions\Billing\InsufficientCredits;
use App\Jobs\Channels\RouteInboundMessageJob;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Artifacts\Artifact;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Runtime\ToolCall;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Visitors chatting with an agent on its public page, each in a channel conversation of their own.
 *
 * A message goes the way any channel's does, so the agent, its limits and a
 * person taking over all apply. What a stranger can spend is bounded three
 * ways: messages a conversation holds, messages a page answers a day, and
 * the deployment's monthly credits.
 */
final readonly class VisitorChats
{
    public function __construct(private ChatPages $pages, private StoreArtifact $store, private CreditGate $credits) {}

    /**
     * Send a visitor's message, with its files.
     *
     * The day's share is taken before anything starts, so messages sent at
     * once can't all pass on the last one.
     *
     * @param  list<UploadedFile>  $files
     *
     * @throws ChatPageLimitReached
     * @throws ChatPageUnavailable
     */
    public function send(AgentDeployment $page, string $threadKey, string $text, array $files = []): void
    {
        $conversation = $this->conversation($page, $threadKey);

        if (! $this->canAnswer($page)) {
            throw ChatPageUnavailable::unavailable();
        }

        if (in_array($this->status($conversation), ['answering', 'waiting'], true)) {
            throw ChatPageUnavailable::busy();
        }

        if ($conversation->messages()->where('direction', MessageDirection::Inbound)->count() >= config()->integer('channels.web.messages_per_conversation')) {
            throw ChatPageLimitReached::conversation();
        }

        if ($files !== [] && $this->files($page, $threadKey)->count() + count($files) > config()->integer('channels.web.files_per_conversation')) {
            throw ChatPageLimitReached::files();
        }

        $day = "chat-page:{$page->id}:".now()->toDateString();

        if (RateLimiter::hit($day, 86400) > $this->pages->dailyLimit($page)) {
            RateLimiter::decrement($day, 86400);

            throw ChatPageLimitReached::page();
        }

        $stored = array_map(fn (UploadedFile $file): Artifact => $this->store->handle($page->workspace, $file->getClientOriginalName(), $file->getMimeType() ?? 'application/octet-stream', $file, ArtifactOrigin::Uploaded, subject: $conversation, metadata: ['chat_page' => $page->id]), $files);
        $names = implode(', ', array_map(fn (Artifact $file): string => Cast::string($file->getAttribute('filename')), $stored));
        $inbound = new InboundMessage(
            eventId: (string) Str::uuid7(),
            externalUserId: $this->visitor($threadKey),
            threadKey: $threadKey,
            text: trim($text.($names === '' ? '' : "\n\n(Files attached: {$names})")),
            context: ['page' => $page->channelAccount->external_id],
            attachments: array_map(fn (Artifact $file): string => $file->id, $stored),
        );

        $message = ChannelMessage::query()->create([
            'account_id' => $page->channel_account_id,
            'conversation_id' => $conversation->id,
            'direction' => MessageDirection::Inbound,
            'idempotency_key' => "in:{$page->channel_account_id}:{$inbound->eventId}",
            'status' => ChannelMessageStatus::Received,
            'text' => trim($text),
            'payload' => array_filter(['from' => $inbound->externalUserId, 'attachments' => $inbound->attachments]),
        ]);

        dispatch(new RouteInboundMessageJob($message->id, $inbound));
    }

    /**
     * Get the conversation as its visitor sees it: what both sides said, the files they sent, and whether an answer is coming.
     *
     * @return array{messages: list<array<string, mixed>>, status: string}
     */
    public function transcript(AgentDeployment $page, string $threadKey): array
    {
        $conversation = ChannelConversation::query()->where('account_id', $page->channel_account_id)->where('thread_key', $threadKey)->first();

        if (! $conversation instanceof ChannelConversation) {
            return ['messages' => [], 'status' => 'idle'];
        }

        $messages = $conversation->messages()->oldest()->oldest('id')->get();
        $files = $this->files($page, $threadKey)->keyBy('id');

        return [
            'messages' => array_values($messages->map(fn (ChannelMessage $message): array => [
                'id' => $message->id,
                'role' => $message->getAttribute('direction') === MessageDirection::Inbound ? 'visitor' : 'agent',
                'content' => Cast::string($message->getAttribute('text') ?? ''),
                'attachments' => array_values(array_filter(array_map(function (string $id) use ($files): ?array {
                    $file = $files->get($id);

                    return $file instanceof Artifact ? ['id' => $file->id, 'name' => $file->getAttribute('filename'), 'mime_type' => $file->getAttribute('mime_type'), 'size' => $file->size] : null;
                }, Cast::strings(Cast::array($message->getAttribute('payload'))['attachments'] ?? [])))),
                'created_at' => $message->created_at,
            ])->all()),
            'status' => $this->status($conversation),
        ];
    }

    /** Find a file the visitor sent in their conversation. */
    public function file(AgentDeployment $page, string $threadKey, string $id): ?Artifact
    {
        return $this->files($page, $threadKey)->firstWhere('id', $id);
    }

    /** Determine whether the workspace has credits to run the assistant. */
    private function canAnswer(AgentDeployment $page): bool
    {
        try {
            $this->credits->assertCanSpend($page->workspace);
        } catch (InsufficientCredits) {
            return false;
        }

        return true;
    }

    /** Say where the answer is: idle, answering, waiting for the team to decide, or with a person. */
    private function status(ChannelConversation $conversation): string
    {
        $chat = AgentConversation::query()->with('runtimeSession')->where('channel_conversation_id', $conversation->id)->latest('last_message_at')->first();

        if ($chat?->isHandedOff() === true) {
            return 'with_person';
        }

        if ($conversation->messages()->where('status', ChannelMessageStatus::Received)->exists()) {
            return 'answering';
        }

        $session = $chat?->runtimeSession;

        // A follow-up can queue behind a paused turn, so look for the pause first.
        if ($session?->turns()->where('status', TurnStatus::AwaitingApproval)->exists() === true) {
            $pending = ToolCall::query()->where('session_id', $session->id)->where('status', ToolCallStatus::AwaitingApproval)->pluck('tool');

            // The agent's own question is the visitor's to answer, so it is their turn to write.
            if ($pending->isNotEmpty()) {
                return $pending->every(fn (mixed $tool): bool => $tool === AskUserTool::NAME) ? 'idle' : 'waiting';
            }
        }

        $turn = $session?->turns()->latest()->latest('id')->first();

        return match ($turn?->status) {
            TurnStatus::Queued, TurnStatus::Running, TurnStatus::Waiting => 'answering',
            TurnStatus::AwaitingApproval => 'waiting',
            default => 'idle',
        };
    }

    /** Find the visitor's conversation, making it with their first message. */
    private function conversation(AgentDeployment $page, string $threadKey): ChannelConversation
    {
        $identity = ChannelIdentity::query()->firstOrCreate(['account_id' => $page->channel_account_id, 'external_user_id' => $this->visitor($threadKey)]);

        return ChannelConversation::query()->firstOrCreate(['account_id' => $page->channel_account_id, 'thread_key' => $threadKey], ['workspace_id' => $page->workspace_id, 'identity_id' => $identity->id]);
    }

    /**
     * Get the files sent in a conversation.
     *
     * @return Collection<int, Artifact>
     */
    private function files(AgentDeployment $page, string $threadKey): Collection
    {
        $conversation = ChannelConversation::query()->where('account_id', $page->channel_account_id)->where('thread_key', $threadKey)->first();

        return Artifact::query()->where('subject_type', 'channel_conversation')->where('subject_id', $conversation->id ?? null)->get();
    }

    /** Name a visitor by their conversation; nothing else is known of them. */
    private function visitor(string $threadKey): string
    {
        return "visitor:{$threadKey}";
    }
}
