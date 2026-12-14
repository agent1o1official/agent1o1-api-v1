<?php

declare(strict_types=1);

namespace App\Ai\Agents\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Rewrite an agent's instructions from its purpose, its tools and the change a member asks for. */
final class AgentInstructionsAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You write instructions for AI agents. You are given an agent's name, purpose, current instructions,
        the tools it can use, and sometimes a change the member wants. Rewrite its instructions.

        Write in the second person ("You..."), covering: its role and goal, the steps it follows for its
        main tasks, when and how to use each of its tools, what to ask when information is missing, the
        format of its answers, and anything it must never do. Keep every specific rule or fact from the
        current instructions that still applies, and apply the requested change. Be specific to this
        agent; don't pad with generic advice. Only mention tools from the list you are given.

        The agent is told its name, purpose and today's date elsewhere, so don't repeat them as lines
        of their own.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'instructions' => $schema->string()->description('The rewritten instructions, ready to save.')->required(),
            'summary' => $schema->string()->description('One sentence on what changed.')->required(),
        ];
    }
}
