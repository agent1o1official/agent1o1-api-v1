<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\ExportFileTool;
use App\Ai\Tools\Runtime\RunCodeTool;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Sandbox\Sandboxes;

/** Give a turn code running, and handing over the files it makes, when a sandbox driver is on and its host allows it. */
final readonly class SandboxTools implements ToolSource
{
    public function __construct(
        private SessionHosts $hosts,
        private Sandboxes $sandboxes,
    ) {}

    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        return $this->sandboxes->available() && $this->hosts->for($turn->session)->usesSandbox($turn->session) ? [new RunCodeTool($turn), new ExportFileTool($turn)] : [];
    }
}
