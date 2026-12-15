<?php

declare(strict_types=1);

namespace App\Ai\Agents\Agents;

use App\Models\Agents\Agent as AgentModel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Draft an agent from a member's description of what it should do. */
final class AgentDraftAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You design AI agents. Given a person's description of the agent they want, draft it.
        Write its instructions in the second person ("You..."), covering: its role and goal, the steps it follows for its main task,
        what to ask when information is missing, the format of its output, and anything it must never do. Be specific to the request;
        don't pad with generic advice, and don't claim access to tools or data they didn't mention.
        Pick the icon and color that best fit its purpose.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('At most 4 words.')->required(),
            'description' => $schema->string()->description('One sentence on what it does.')->required(),
            'instructions' => $schema->string()->required(),
            'icon' => $schema->string()->enum(AgentModel::ICONS)->required(),
            'color' => $schema->string()->enum(AgentModel::COLORS)->required(),
        ];
    }
}
