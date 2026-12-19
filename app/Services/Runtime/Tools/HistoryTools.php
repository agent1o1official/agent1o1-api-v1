<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\ReadToolResultTool;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;

/** Let every turn read earlier tool results the history cut short. */
final readonly class HistoryTools implements ToolSource
{
    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        return [new ReadToolResultTool($turn->session)];
    }
}
