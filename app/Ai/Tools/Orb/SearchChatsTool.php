<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\ThreadKind;
use App\Models\Orb\Message;
use App\Models\Runtime\Session;
use App\Services\Ai\UntrustedContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Search the member's past chats with Orb, across the main thread, topics and tasks; offered only while they allow chat search. */
final readonly class SearchChatsTool implements Tool
{
    public const string NAME = 'search_chats';

    private const int RESULTS = 15;

    private const int SNIPPET = 400;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches the person\'s earlier chats with you, in every thread, topic and task, for messages with these words. Use it when they refer to something said before that isn\'t in this chat.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $words = array_slice(array_filter(preg_split('/\s+/', $request->string('query')->trim()->toString()) ?: []), 0, 6);

        if ($words === []) {
            return 'Give some words to look for.';
        }

        $hits = Message::query()
            ->whereHas('thread', fn (Builder $threads): Builder => $threads->where('workspace_id', $this->session->workspace_id)->where('user_id', $this->session->user_id)->where('kind', '!=', ThreadKind::Private))
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->whereLike('content', '%'.addcslashes($word, '\\%_').'%');
                }
            })
            ->with('thread')
            ->latest()
            ->limit(self::RESULTS)
            ->get();

        if ($hits->isEmpty()) {
            return 'Nothing in their earlier chats matches.';
        }

        return UntrustedContent::wrap('past_chats', $hits->map(fn (Message $message): string => '['.($message->created_at?->toDateString() ?? '').' · '.($message->thread->title ?? $message->thread->kind->value)."] {$message->role->value}: ".Str::limit($message->content, self::SNIPPET))->implode("\n"));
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
}
