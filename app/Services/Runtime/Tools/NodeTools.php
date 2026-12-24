<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\NodeTool;
use App\Contracts\Integrations\HandledByEngine;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Runtime\Hosts\SessionHosts;

/** Give a turn the integration steps its host bound, skipping types that no longer exist or only run inside a workflow. */
final readonly class NodeTools implements ToolSource
{
    public function __construct(
        private SessionHosts $hosts,
        private NodeRegistry $nodes,
    ) {}

    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        $tools = [];

        foreach ($this->hosts->for($turn->session)->nodeBindings($turn->session) as $binding) {
            if (! $this->nodes->has($binding->type)) {
                continue;
            }

            $node = $this->nodes->resolve($binding->type);

            if (! $node instanceof HandledByEngine) {
                $tools[] = new NodeTool($node, $binding, $turn);
            }
        }

        return $tools;
    }
}
