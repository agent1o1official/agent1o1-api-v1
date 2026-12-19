<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Enums\Runtime\MessageRole;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Services\Ai\UntrustedContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Read one of this person's earlier chats with the agent, around a message a search found. */
final readonly class ReadPastChatTool implements Tool
{
    public const string NAME = 'read_past_chat';

    private const int MESSAGES = 40;

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Reads one of your earlier chats with this person by its chat_id, from '.SearchPastChatsTool::NAME.'. Pass message_id to read up to just after that message; without it you get the latest part of the chat.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $chat = SearchPastChatsTool::earlier($this->conversation)->find($request->string('chat_id')->trim()->toString());

        if (! $chat instanceof AgentConversation || $chat->runtime_session_id === null) {
            return 'No earlier chat of yours with this person has that id.';
        }

        $messages = Message::query()->current()->where('session_id', $chat->runtime_session_id)->whereIn('role', [MessageRole::User, MessageRole::Assistant]);
        $around = $request->string('message_id')->trim()->toString();
        $anchor = $around === '' ? null : (clone $messages)->find($around);

        if ($anchor instanceof Message) {
            $after = (clone $messages)->where('created_at', '>', $anchor->created_at)->oldest()->oldest('id')->limit(2)->pluck('id');
            $messages->where(fn (Builder $query): Builder => $query->where('created_at', '<=', $anchor->created_at)->orWhereIn('id', $after));
        }

        $page = $messages->latest()->latest('id')->limit(self::MESSAGES)->get()->reverse();

        return UntrustedContent::wrap('past_chat', "Chat \"{$chat->title}\" from ".($chat->created_at?->toDateString() ?? 'earlier').":\n"
            .$page->map(fn (Message $message): string => '['.($message->created_at?->toDateTimeString() ?? '')."] {$message->role->value}: {$message->content}")->implode("\n"));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'chat_id' => $schema->string()->required(),
            'message_id' => $schema->string()->description('A message to read around, from a search result.'),
        ];
    }
}
