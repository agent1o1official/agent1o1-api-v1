<?php

declare(strict_types=1);

namespace App\Services\Workflows\Validation;

use App\Data\Workflows\ValidationIssue;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Services\Integrations\Registry\NodeRegistry;

/**
 * Find what is wrong with a workflow graph: what makes it impossible to store, and what keeps it from publishing.
 *
 * @phpstan-import-type GraphNode from Workflow
 * @phpstan-import-type GraphEdge from Workflow
 */
final readonly class GraphValidator
{
    public function __construct(
        private NodeRegistry $nodes,
        private ConfigSchemaValidator $configValidator,
    ) {}

    /**
     * Get everything that keeps a graph from publishing: its structure, a cycle, an unreachable step, an unknown type, or a step's settings.
     *
     * @param  list<GraphNode>  $nodes
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    public function issues(array $nodes, array $edges): array
    {
        if ($nodes === []) {
            return [new ValidationIssue('Add at least one step before publishing.', detail: 'The graph has no nodes.')];
        }

        $structural = $this->structuralIssues($nodes, $edges);

        if ($structural !== []) {
            return $structural;
        }

        $keys = array_column($nodes, 'key');
        $adjacency = $this->adjacency($edges);
        $cycle = $this->cycleIssues($keys, $adjacency);

        if ($cycle !== []) {
            return $cycle;
        }

        return [
            ...$this->unreachableIssues($keys, $adjacency),
            ...$this->unknownTypeIssues($nodes),
            ...$this->configIssues($nodes, requireFields: true),
        ];
    }

    /**
     * Get what makes a graph impossible to store, which every save checks: a repeated step key, or a connection to a step that isn't there.
     *
     * @param  list<array{key: string}>  $nodes
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    public function structuralIssues(array $nodes, array $edges): array
    {
        $seen = [];
        $issues = [];

        foreach ($nodes as $node) {
            if (isset($seen[$node['key']])) {
                $issues[] = new ValidationIssue("Two steps share the key '{$node['key']}'.", $node['key'], detail: "Duplicate node key '{$node['key']}'.");
            }

            $seen[$node['key']] = true;
        }

        if ($issues !== []) {
            return $issues;
        }

        foreach ($edges as $edge) {
            if (! isset($seen[$edge['from']])) {
                $issues[] = new ValidationIssue('A connection starts from a step that no longer exists.', detail: "Edge references unknown source node '{$edge['from']}'.");
            }

            if (! isset($seen[$edge['to']])) {
                $issues[] = new ValidationIssue('A connection points to a step that no longer exists.', detail: "Edge references unknown target node '{$edge['to']}'.");
            }
        }

        return $issues;
    }

    /**
     * Get the settings problems of steps whose node has a schema.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    public function configIssues(array $nodes, bool $requireFields): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $schema = $this->nodes->descriptor($node['type'])?->configSchema;

            if ($schema === null) {
                continue;
            }

            foreach ($this->configValidator->issues($schema, $node['config'], requireFields: $requireFields) as $issue) {
                $issues[] = ValidationIssue::forNodeConfig($node['key'], $issue);
            }
        }

        return $issues;
    }

    /**
     * Drop exact repeats of a connection, which change nothing and sit invisibly on top of their twin.
     *
     * @param  list<GraphEdge>  $edges
     *
     * @return list<GraphEdge>
     */
    public static function uniqueEdges(array $edges): array
    {
        $unique = [];

        foreach ($edges as $edge) {
            $unique[json_encode([$edge['from'], $edge['to'], $edge['condition']], JSON_THROW_ON_ERROR)] = $edge;
        }

        return array_values($unique);
    }

    /**
     * Get the plain texts of issues.
     *
     * @param  list<ValidationIssue>  $issues
     *
     * @return list<string>
     */
    public static function texts(array $issues): array
    {
        return array_map(fn (ValidationIssue $issue): string => $issue->text(), $issues);
    }

    /**
     * Map each step to the steps a healthy run moves on to, leaving out failure-only connections.
     *
     * @param  list<GraphEdge>  $edges
     *
     * @return array<string, list<string>>
     */
    private function adjacency(array $edges): array
    {
        $adjacency = [];

        foreach ($edges as $edge) {
            if ($edge['condition'] !== WorkflowEdge::ERROR_CONDITION) {
                $adjacency[$edge['from']][] = $edge['to'];
            }
        }

        return $adjacency;
    }

    /**
     * Find a connection that loops back.
     *
     * @param  list<string>  $keys
     * @param  array<string, list<string>>  $adjacency
     *
     * @return list<ValidationIssue>
     */
    private function cycleIssues(array $keys, array $adjacency): array
    {
        $state = array_fill_keys($keys, 0);

        foreach ($keys as $key) {
            if ($state[$key] === 0 && $this->hasCycleFrom($key, $adjacency, $state)) {
                return [new ValidationIssue('The workflow loops back on itself. Remove the connection that closes the loop, or use a Loop step.', detail: 'The graph contains a cycle.')];
            }
        }

        return [];
    }

    /**
     * Walk from a step, finding a step already on the path.
     *
     * @param  array<string, list<string>>  $adjacency
     * @param  array<string, int>  $state  0 unvisited, 1 on the path, 2 done
     */
    private function hasCycleFrom(string $key, array $adjacency, array &$state): bool
    {
        $state[$key] = 1;

        foreach ($adjacency[$key] ?? [] as $next) {
            if (($state[$next] ?? 2) === 1 || (($state[$next] ?? 2) === 0 && $this->hasCycleFrom($next, $adjacency, $state))) {
                return true;
            }
        }

        $state[$key] = 2;

        return false;
    }

    /**
     * Find steps no start step leads to.
     *
     * @param  list<string>  $keys
     * @param  array<string, list<string>>  $adjacency
     *
     * @return list<ValidationIssue>
     */
    private function unreachableIssues(array $keys, array $adjacency): array
    {
        $targets = [];

        foreach ($adjacency as $next) {
            foreach ($next as $key) {
                $targets[$key] = true;
            }
        }

        $queue = array_values(array_filter($keys, fn (string $key): bool => ! isset($targets[$key])));
        $visited = array_fill_keys($queue, true);

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($adjacency[$current] ?? [] as $next) {
                if (! isset($visited[$next])) {
                    $visited[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        $issues = [];

        foreach ($keys as $key) {
            if (! isset($visited[$key])) {
                $issues[] = new ValidationIssue("This step isn't connected to the start of the workflow, so it would never run.", $key, detail: "Node '{$key}' is unreachable from any entry node.");
            }
        }

        return $issues;
    }

    /**
     * Find steps whose type no longer exists.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function unknownTypeIssues(array $nodes): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if (! $this->nodes->has($node['type'])) {
                $issues[] = new ValidationIssue("This step's type no longer exists. Replace or remove it.", $node['key'], detail: "Node '{$node['key']}': there is no node type [{$node['type']}].");
            }
        }

        return $issues;
    }
}
