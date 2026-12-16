<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Data\Workflows\StepOptions;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Models\Workflows\WorkflowVersion;

/**
 * Read the published graph a run is pinned to, never the editable draft.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 */
final class RunGraph
{
    /**
     * Get the run's graph.
     *
     * @return Graph
     */
    public static function of(Run $run): array
    {
        return WorkflowVersion::query()->findOrFail($run->workflow_version_id)->graph;
    }

    /**
     * Determine whether a run goes on past a step that failed, as the step is set to; a rejected approval never does, as no one meant it to.
     *
     * @param  Graph  $graph
     */
    public static function carriesOn(array $graph, string $key): bool
    {
        $node = self::node($graph, $key);

        return $node['type'] !== 'human_approval' && ! self::handlesError($graph, $key) && StepOptions::fromNodeConfig($node['config'])->continueOnError;
    }

    /**
     * Determine whether a step has a connection to follow when it fails.
     *
     * @param  Graph  $graph
     */
    public static function handlesError(array $graph, string $key): bool
    {
        return array_any($graph['edges'], fn (array $edge): bool => $edge['from'] === $key && $edge['condition'] === WorkflowEdge::ERROR_CONDITION);
    }

    /**
     * Get one step of a graph, or a bare stand-in when it's gone.
     *
     * @param  Graph  $graph
     *
     * @return GraphNode
     */
    public static function node(array $graph, string $key, string $type = ''): array
    {
        foreach ($graph['nodes'] as $node) {
            if ($node['key'] === $key) {
                return $node;
            }
        }

        return ['key' => $key, 'type' => $type, 'config' => []];
    }
}
