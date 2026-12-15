<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Models\Agents\AgentConversation;
use App\Services\Agents\AgentFollowUps;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Cancel a follow-up the agent set for this person. */
final readonly class CancelFollowUpTool implements Tool
{
    public const string NAME = 'cancel_follow_up';

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Cancels one of your waiting follow-ups, by the id list_follow_ups gives.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return resolve(AgentFollowUps::class)->cancel($this->conversation, $request->string('id')->toString()) ? 'Cancelled.' : 'There is no such follow-up waiting.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->required()];
    }
}
