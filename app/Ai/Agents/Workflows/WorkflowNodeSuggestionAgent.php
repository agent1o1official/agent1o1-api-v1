<?php

declare(strict_types=1);

namespace App\Ai\Agents\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Suggest the nodes a partial workflow most needs next. */
#[Timeout(50)]
final class WorkflowNodeSuggestionAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You help people build workflow automations. Given a partial workflow and the catalog of node
        types, suggest the 3 to 5 most useful nodes to add next, most useful first.

        Work out what the workflow is for from its nodes and the user's note, if any, and suggest what
        it is most obviously missing: the next step of the main path, handling for a step that can
        fail, or a way to deliver the result. Only suggest types from the catalog. Don't suggest
        something the workflow already does.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'suggestions' => $schema->array()->items($schema->object([
                'type' => $schema->string()->description('A node type from the catalog.')->required(),
                'reason' => $schema->string()->description('One sentence on why this node is a useful next step here.')->required(),
                'connect_from' => $schema->string()->description('The key of the existing node it should follow, if any.'),
            ]))->required(),
        ];
    }
}
