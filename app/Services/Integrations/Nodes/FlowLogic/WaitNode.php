<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Pauses the run until an outside system calls its one-time callback URL, or until it times out. */
#[AsNode(type: 'wait', category: 'flow-logic', icon: 'hourglass')]
final class WaitNode extends EngineNode
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Wait';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Pauses the run until an external callback resumes it, or until it times out.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'timeout_seconds' => ['type' => ['integer', 'null'], 'title' => 'Time out after (seconds)', 'description' => 'Leave empty to wait indefinitely.', 'x-widget' => 'number'],
            'continue_on_timeout' => Field::boolean('Continue on timeout', 'Carry on instead of failing the run when it times out.'),
        ]];
    }
}
