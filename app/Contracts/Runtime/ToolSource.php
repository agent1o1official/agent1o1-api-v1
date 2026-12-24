<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Models\Runtime\Turn;
use Laravel\Ai\Contracts\Tool;

/** A shared supply of tools any host's turns can use, such as integration steps or skills. */
interface ToolSource
{
    /**
     * Get the tools for a turn.
     *
     * @return list<Tool>
     */
    public function tools(Turn $turn): array;
}
