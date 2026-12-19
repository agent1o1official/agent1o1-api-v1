<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\ForgetTool;
use App\Ai\Tools\Runtime\RecallMemoriesTool;
use App\Ai\Tools\Runtime\RememberTool;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Memory\MemoryStore;

/** Give a turn remember and forget when its host keeps memory, and recall when there is more than the instructions show. */
final readonly class MemoryTools implements ToolSource
{
    public function __construct(
        private SessionHosts $hosts,
        private MemoryStore $memories,
    ) {}

    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $scope = $this->hosts->for($session)->memoryScope($session);

        if ($scope === null || $session->user_id === null) {
            return [];
        }

        $tools = [new RememberTool($session, $scope), new ForgetTool($session, $scope)];

        if ($this->memories->count($session, $scope) > config()->integer('runtime.memory.injected_memories')) {
            $tools[] = new RecallMemoriesTool($session, $scope);
        }

        return $tools;
    }
}
