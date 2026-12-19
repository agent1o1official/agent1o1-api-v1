<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Models\Agents\AgentConversation;
use App\Services\Agents\AgentFollowUps;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** List the follow-ups an agent has waiting for this person. */
final readonly class ListFollowUpsTool implements Tool
{
    public const string NAME = 'list_follow_ups';

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists the follow-ups you have waiting for this person, with their ids and next run.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return resolve(AgentFollowUps::class)->describe($this->conversation);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
