<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\ThreadKind;
use App\Models\Orb\Message;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Read the latest messages of one of the member's topics. */
final readonly class ReadTopicTool implements Tool
{
    public const string NAME = 'read_topic';

    private const int MESSAGES = 30;

    private const int MESSAGE_CHARS = 1000;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Reads the latest messages of one of the person\'s topic chats by its id, to pick up what was said there.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $topic = self::topic($this->session, $request->string('topic_id')->toString());

        if (! $topic instanceof Thread) {
            return 'No such topic.';
        }

        $lines = $topic->messages()->latest()->limit(self::MESSAGES)->get()->reverse()
            ->map(fn (Message $message): string => "{$message->role->value}: ".Str::limit($message->content, self::MESSAGE_CHARS));

        return $lines->isEmpty() ? "The topic \"{$topic->title}\" has no messages yet." : "Topic \"{$topic->title}\":\n".$lines->implode("\n");
    }

    /** Find one of the session member's topics in its workspace. */
    public static function topic(Session $session, string $id): ?Thread
    {
        return Thread::query()->where('workspace_id', $session->workspace_id)->where('user_id', $session->user_id)->where('kind', ThreadKind::Topic)->find($id);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['topic_id' => $schema->string()->required()];
    }
}
