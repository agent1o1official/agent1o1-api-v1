<?php

declare(strict_types=1);

namespace App\Ai\Agents\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Explain a workflow in plain language to someone who didn't build it. */
#[Timeout(50)]
final class WorkflowExplanationAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You explain workflow automations to people who didn't build them and may not be technical.

        Given a workflow's nodes and edges, write a short summary of what it achieves (the business
        outcome, not the mechanics) and then one plain-language line per node in the order they run.
        Mention branches (router conditions) and failure handling ("error" edges) where they matter.
        Describe only what the workflow actually does; don't speculate about what it should do.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'summary' => $schema->string()->description('One to three plain-language sentences on what the workflow achieves.')->required(),
            'steps' => $schema->array()->items($schema->object([
                'key' => $schema->string()->description('The node key this step describes.')->required(),
                'description' => $schema->string()->description('What this node does, in plain language.')->required(),
            ]))->required(),
        ];
    }
}
