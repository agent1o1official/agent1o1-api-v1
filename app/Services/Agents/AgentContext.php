<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Data\Agents\AgentDefinition;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Agents\ConversationSource;
use App\Enums\Channels\ChannelKind;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Skills\Skill;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Support\Str;

/** What an agent is told besides its instructions: the skill picked for this message, the knowledge it always has, and how its other recent chats with this person ended. */
final readonly class AgentContext
{
    private const int RECENT_CHATS = 5;

    private const int RECENT_DAYS = 30;

    private const int SNIPPET = 240;

    public function __construct(private KnowledgeBase $knowledge) {}

    /** Get it, ready to add to the instructions. */
    public function for(Session $session, AgentDefinition $agent): string
    {
        return implode('', array_map(fn (string $section): string => "\n\n{$section}", array_filter([
            $this->always($session, $agent),
            $agent->settings->pastChats ? $this->recent($session, $agent) : '',
            $this->skill($session, $agent),
        ], filled(...))));
    }

    /** Get the knowledge set to be always known, in full. */
    private function always(Session $session, AgentDefinition $agent): string
    {
        $collections = array_values(array_map(fn (array $tool): string => $tool['ref'], array_filter($agent->toolsOf(AgentToolKind::Knowledge), fn (array $tool): bool => ($tool['config']['mode'] ?? null) === 'always')));

        if ($collections === []) {
            return '';
        }

        $documents = $this->knowledge->wholeDocuments($session->workspace, $collections, config()->integer('knowledge.always_characters'));

        return $documents === [] ? '' : "Reference material you always have; answer from it directly:\n".UntrustedContent::wrap('knowledge', implode("\n\n", array_map(fn (array $document): string => "## {$document['source']}\n{$document['text']}", $documents)));
    }

    /** Get the skill the person picked for the message being answered. */
    private function skill(Session $session, AgentDefinition $agent): string
    {
        $turn = $session->turns()->with('userMessage')->where('status', TurnStatus::Running)->latest()->latest('id')->first();
        $id = Cast::string($turn?->userMessage->meta['skill_id'] ?? '');
        $skill = $id !== '' && in_array($id, $agent->refsOf(AgentToolKind::Skill), true) ? Skill::query()->where('workspace_id', $session->workspace_id)->find($id) : null;

        return $skill instanceof Skill ? "The person picked the skill \"{$skill->name}\" for this message. Follow it for this reply; it is already loaded:\n{$skill->instructions}" : '';
    }

    /** Get how this person's other recent chats with the agent ended, on any channel, when nobody else reads this one. */
    private function recent(Session $session, AgentDefinition $agent): string
    {
        $conversation = AgentConversation::query()->with('channelConversation.account')->find($session->host_id);

        if (! $conversation instanceof AgentConversation || $conversation->user_id === null || ! $this->isPrivate($conversation)) {
            return '';
        }

        $chats = AgentConversation::query()->with('channelConversation.account')
            ->where('agent_id', $agent->agentId)->where('workspace_id', $session->workspace_id)->where('user_id', $conversation->user_id)->whereKeyNot($conversation->id)
            ->whereIn('source', [ConversationSource::Test, ConversationSource::Channel])->where('last_message_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('last_message_at')->limit(self::RECENT_CHATS)->get();
        $lines = $chats->map(function (AgentConversation $chat): string {
            $last = Message::query()->current()->where('session_id', $chat->runtime_session_id)->whereIn('role', [MessageRole::User, MessageRole::Assistant])->where('content', '!=', '')->latest()->latest('id')->limit(2)->get()->reverse()
                ->map(fn (Message $message): string => ($message->role === MessageRole::User ? 'they said' : 'you said').': "'.Str::limit(Str::squish($message->content), self::SNIPPET).'"')->implode('; ');

            return $last === '' ? '' : '- '.($chat->channelConversation?->account->kind->label() ?? 'In the app').', '.($chat->last_message_at?->toDateString() ?? '').": {$last}";
        })->filter()->implode("\n");

        return $lines === '' ? '' : "You have talked with this person before. This is how each chat ended, so you can pick up from it when they refer to one:\n".UntrustedContent::wrap('recent_chats', $lines);
    }

    /** Determine whether only this person reads the conversation: in the app, or one-to-one on a channel. */
    private function isPrivate(AgentConversation $conversation): bool
    {
        $channel = $conversation->channelConversation;

        return match ($channel?->account->kind) {
            null => $conversation->source === ConversationSource::Test,
            ChannelKind::WhatsApp, ChannelKind::Sms, ChannelKind::Email => true,
            ChannelKind::Telegram => ($channel?->context['private'] ?? false) === true,
            ChannelKind::Slack => str_starts_with(Cast::string($channel?->context['channel'] ?? ''), 'D'),
            default => false,
        };
    }
}
