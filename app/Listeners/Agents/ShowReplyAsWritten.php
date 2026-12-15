<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\Agents\ConversationSource;
use App\Events\Runtime\TurnActivity;
use App\Models\Agents\AgentConversation;
use App\Services\Channels\LiveReplies;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;

/** Show a customer an agent's reply while it is written, where their channel can. */
final readonly class ShowReplyAsWritten
{
    public function __construct(private LiveReplies $replies) {}

    /** Handle the event. */
    public function handle(TurnActivity $event): void
    {
        $text = $event->type === 'delta' ? Cast::string($event->payload['delta'] ?? '') : '';

        if ($text === '') {
            return;
        }

        $id = Cache::remember("agent-turn-channel:{$event->turnId}", 3600, fn (): string => Cast::string(AgentConversation::query()->where('source', ConversationSource::Channel)->where('runtime_session_id', $event->sessionId)->whereNull('handed_off_at')->value('channel_conversation_id')));
        $conversation = $id === '' ? null : AgentConversation::query()->with('channelConversation.account')->where('channel_conversation_id', $id)->first()?->channelConversation;

        if ($conversation !== null) {
            $this->replies->append($conversation, "agent:{$event->turnId}", (string) preg_replace('/ ?\[[KD][0-9A-F]{6}\]/', '', $text));
        }
    }
}
