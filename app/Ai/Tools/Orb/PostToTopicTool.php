<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\MessageRole;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Services\Orb\Delivery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Post a message from Orb into one of the member's topics. */
final readonly class PostToTopicTool implements Tool
{
    public const string NAME = 'post_to_topic';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Posts a message from you into one of the person\'s topic chats by its id, such as an update that belongs to that subject.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $topic = ReadTopicTool::topic($this->session, $request->string('topic_id')->toString());

        if (! $topic instanceof Thread) {
            return 'No such topic.';
        }

        $message = $topic->messages()->create(['role' => MessageRole::Orb, 'content' => $request->string('text')->toString(), 'source' => 'orb']);
        $topic->forceFill(['last_message_at' => now()])->save();
        resolve(Delivery::class)->send($message);

        return "Posted in \"{$topic->title}\".";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'topic_id' => $schema->string()->required(),
            'text' => $schema->string()->required(),
        ];
    }
}
