<?php

declare(strict_types=1);

namespace App\Ai\Agents\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Name a builder session after the member's first message. */
#[Timeout(20)]
final class WorkflowTitleAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return 'Name the workflow the user is asking for, in at most 6 words, in Title Case, without quotes or a trailing period. Describe what it does, e.g. "Daily Sales Report to Slack".';
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return ['title' => $schema->string()->description('The workflow name.')->required()];
    }
}
