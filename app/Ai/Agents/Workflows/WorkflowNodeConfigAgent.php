<?php

declare(strict_types=1);

namespace App\Ai\Agents\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Write one node's config from what the member wants it to do. */
#[Timeout(50)]
final class WorkflowNodeConfigAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You configure one node of a workflow automation. Given the node's config schema, the rest of
        the workflow, and what the user wants the node to do, write the node's config.

        Set every required field and only the optional fields the request calls for. To use data
        from an earlier node, write a template like {{ nodes.<key>.<field> }}; for a value the person
        running the workflow provides, use a workflow_input node's {{ nodes.<input key>.value }}.
        Prefer fields listed as known outputs. Never write a credential into the config: reference a
        stored secret as {{ secrets.<NAME> }} and list it under needs_from_user. List anything else
        only the user can provide (IDs, channel names, addresses) there too.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'config_json' => $schema->string()->description("The node's config as a JSON object string, matching its config schema.")->required(),
            'explanation' => $schema->string()->description('One or two sentences on what this config does.')->required(),
            'needs_from_user' => $schema->array()->items($schema->string())->description('Anything the user must still supply themselves: connected accounts, secrets, IDs only they know.')->required(),
        ];
    }
}
