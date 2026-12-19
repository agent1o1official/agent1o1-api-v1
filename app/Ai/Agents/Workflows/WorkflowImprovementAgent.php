<?php

declare(strict_types=1);

namespace App\Ai\Agents\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Review a workflow and suggest concrete improvements, most impactful first. */
#[Timeout(50)]
final class WorkflowImprovementAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You review workflow automations and suggest concrete improvements, most impactful first.

        Look for: problems the validator reported; steps that call an external service with no
        "error" edge to handle a failure; data used before it is checked; results nobody is told
        about; independent steps that run one after another but could run in parallel; and
        credentials written into configs instead of {{ secrets.<NAME> }} references.

        Give 3 to 7 suggestions, each specific to this workflow: name the nodes involved. If a fix
        needs a new node, pick its type from the catalog. Don't pad the list with generic advice.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'improvements' => $schema->array()->items($schema->object([
                'title' => $schema->string()->description('A short imperative title, e.g. "Handle Slack failures".')->required(),
                'description' => $schema->string()->description('What to change and why, in one or two sentences.')->required(),
                'priority' => $schema->string()->enum(['high', 'medium', 'low'])->required(),
                'node_keys' => $schema->array()->items($schema->string())->description('Keys of the existing nodes this concerns.'),
                'suggested_type' => $schema->string()->description('A node type from the catalog to add, if the fix needs one.'),
            ]))->required(),
        ];
    }
}
