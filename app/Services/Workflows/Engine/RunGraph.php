<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Data\Workflows\StepOptions;
use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Models\Workflows\WorkflowVersion;

/**
 * Read the published graph a run is pinned to, never the editable draft.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 * @phpstan-import-type GraphEdge from Workflow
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
     * Determine whether a connection is taken: error connections on failure, plain ones on success, conditioned ones when the result matches.
     *
     * A plain connection is also taken past a failure the step is set to carry on from, and never from a Filter that didn't pass.
     *
     * @param  GraphEdge  $edge
     * @param  Graph  $graph
     */
    public static function edgeTaken(array $edge, NodeRun $settled, array $graph): bool
    {
        $isError = $edge['condition'] === WorkflowEdge::ERROR_CONDITION;

        return match (true) {
            $settled->status === NodeRunStatus::Failed => $isError || ($edge['condition'] === null && self::carriesOn($graph, $settled->key)),
            $settled->status !== NodeRunStatus::Completed, $isError => false,
            $edge['condition'] === null => $settled->type !== 'filter' || ($settled->output['passed'] ?? true) !== false,
            default => ($settled->output['result'] ?? null) === $edge['condition'],
        };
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
