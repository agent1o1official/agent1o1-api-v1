<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\InvokeSubagentTool;
use App\Ai\Tools\Runtime\WaitForSubagentsTool;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Hosts\SessionHosts;

/** Give a top-level session's turns the tools to hand out tasks, when its host names sub-agents. */
final readonly class SubagentTools implements ToolSource
{
    public function __construct(private SessionHosts $hosts) {}

    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;

        if ($session->parent_session_id !== null) {
            return [];
        }

        $targets = $this->hosts->for($session)->subagents($session);

        return $targets === [] ? [] : [new InvokeSubagentTool($session, $targets), new WaitForSubagentsTool($session)];
    }
}
