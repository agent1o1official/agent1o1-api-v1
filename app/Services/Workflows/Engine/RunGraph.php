<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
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
