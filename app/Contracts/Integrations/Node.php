<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Data\Integrations\NodeContext;

/**
 * One step a workflow or an agent can run: post a Slack message, extract data with AI, and so on.
 *
 * Its type and category come from the AsNode attribute on the class.
 */
interface Node
{
    /** Get the name people see. */
    public function name(): string;

    /** Get what it does, in one sentence. */
    public function description(): string;

    /**
     * Get the JSON schema of its settings, built with Field.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array;

    /**
     * Run it with its settings, and get its output.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    public function execute(NodeContext $context, array $config): array;
}
