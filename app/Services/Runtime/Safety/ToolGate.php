<?php

declare(strict_types=1);

namespace App\Services\Runtime\Safety;

use App\Ai\Tools\Runtime\GuardedTool;
use App\Contracts\Runtime\ActsWithEffect;
use App\Contracts\Runtime\SessionHost;
use App\Enums\Integrations\ActionEffect;
use App\Models\Runtime\Turn;
use Laravel\Ai\Contracts\Tool;

/** Put a turn's tools that change things behind its host's approval threshold. */
final class ToolGate
{
    /**
     * Guard the tools.
     *
     * @param  list<Tool>  $tools
     *
     * @return list<Tool>
     */
    public function guard(array $tools, Turn $turn, SessionHost $host): array
    {
        $threshold = $host->approvalThreshold($turn->session);

        if (! $threshold instanceof ActionEffect) {
            return $tools;
        }

        return array_map(fn (Tool $tool): Tool => $tool instanceof ActsWithEffect ? new GuardedTool($tool, $turn, $host, $threshold) : $tool, $tools);
    }
}
