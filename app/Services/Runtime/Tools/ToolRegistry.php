<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\ToolSource;
use App\Models\Runtime\Turn;
use Illuminate\Container\Attributes\Singleton;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\ToolNameResolver;

/**
 * Collect a turn's tools: the host's own, then every shared source's; the first tool of a name wins.
 */
#[Singleton]
final class ToolRegistry
{
    /** @var list<ToolSource> */
    private array $sources = [];

    /** Register a shared source. */
    public function register(ToolSource $source): void
    {
        $this->sources[] = $source;
    }

    /**
     * Get the tools for a turn.
     *
     * @return list<Tool>
     */
    public function forTurn(Turn $turn, SessionHost $host): array
    {
        $tools = [];

        foreach ([$host->tools($turn), ...array_map(fn (ToolSource $source): array => $source->tools($turn), $this->sources)] as $group) {
            foreach ($group as $tool) {
                $tools[ToolNameResolver::resolve($tool)] ??= $tool;
            }
        }

        return array_values($tools);
    }
}
