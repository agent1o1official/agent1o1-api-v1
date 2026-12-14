<?php

declare(strict_types=1);

namespace App\Ai\Agents\Admin;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/** The smallest possible call, used to check a model route answers. */
final class RouteProbeAgent implements Agent
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return 'Reply with the single word OK.';
    }
}
