<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Enums\Agents\ConversationSource;
use App\Enums\Runtime\MessageRole;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Search this person's earlier chats with the agent. */
final readonly class SearchPastChatsTool implements Tool
{
    public const string NAME = 'search_past_chats';

    private const int RESULTS = 15;

    private const int SNIPPET = 400;

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches your earlier chats with this person for messages with these words. Use it when they refer to something from before that isn\'t in this chat; read the whole exchange around a match with '.ReadPastChatTool::NAME.'.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $words = array_slice(array_filter(preg_split('/\s+/', $request->string('query')->trim()->toString()) ?: []), 0, 6);

        if ($words === []) {
            return 'Give some words to look for.';
        }

        $hits = Message::query()
            ->current()
            ->whereIn('role', [MessageRole::User, MessageRole::Assistant])
            ->whereIn('session_id', self::earlier($this->conversation)->select('runtime_session_id'))
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->whereLike('content', '%'.addcslashes($word, '\\%_').'%');
                }
            })
            ->latest()->limit(self::RESULTS)->get();

        if ($hits->isEmpty()) {
            return 'Nothing in your earlier chats matches.';
        }

        $chats = self::earlier($this->conversation)->whereIn('runtime_session_id', $hits->pluck('session_id')->unique())->pluck('id', 'runtime_session_id');

        return UntrustedContent::wrap('past_chats', $hits->map(fn (Message $message): string => '['.($message->created_at?->toDateString() ?? '').' chat_id='.Cast::string($chats->get($message->session_id))." message_id={$message->id}] {$message->role->value}: ".Str::limit($message->content, self::SNIPPET))->implode("\n"));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->required()];
    }

    /**
     * Get the same person's other chats with the same agent.
     *
     * @return Builder<AgentConversation>
     */
    public static function earlier(AgentConversation $conversation): Builder
    {
        return AgentConversation::query()->where('agent_id', $conversation->agent_id)->where('user_id', $conversation->user_id)->whereNotNull('user_id')
            ->whereIn('source', [ConversationSource::Test, ConversationSource::Channel])->whereKeyNot($conversation->id);
    }
}
