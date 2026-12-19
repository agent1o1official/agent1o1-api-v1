<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use App\Models\Workflows\Workflow;

/**
 * What a turn changed in a draft: steps added, updated and removed, and connections added and removed.
 *
 * @phpstan-import-type Graph from Workflow
 */
final class DraftDiff
{
    /**
     * Compare two drafts.
     *
     * @param  Graph  $before
     * @param  Graph  $after
     *
     * @return list<array<string, ?string>>
     */
    public static function between(array $before, array $after): array
    {
        $old = array_column($before['nodes'], null, 'key');
        $new = array_column($after['nodes'], null, 'key');
        $actions = [];

        foreach ($new as $key => $node) {
            $previous = $old[$key] ?? null;

            if ($previous === null) {
                $actions[] = ['type' => 'node_added', 'key' => (string) $key, 'node_type' => $node['type']];
            } elseif ($previous['type'] !== $node['type'] || $previous['config'] != $node['config']) {
                $actions[] = ['type' => 'node_updated', 'key' => (string) $key, 'node_type' => $node['type']];
            }
        }

        foreach ($old as $key => $node) {
            if (! isset($new[$key])) {
                $actions[] = ['type' => 'node_removed', 'key' => (string) $key, 'node_type' => $node['type']];
            }
        }

        $oldEdges = self::edges($before);
        $newEdges = self::edges($after);

        foreach (array_diff_key($newEdges, $oldEdges) as $edge) {
            $actions[] = ['type' => 'edge_added', ...$edge];
        }

        foreach (array_diff_key($oldEdges, $newEdges) as $edge) {
            $actions[] = ['type' => 'edge_removed', ...$edge];
        }

        return $actions;
    }

    /**
     * Key a draft's connections by their ends and condition.
     *
     * @param  Graph  $graph
     *
     * @return array<string, array{from: string, to: string, condition: ?string}>
     */
    private static function edges(array $graph): array
    {
        $edges = [];

        foreach ($graph['edges'] as $edge) {
            $edges[$edge['from']."\0".$edge['to']."\0".$edge['condition']] = ['from' => $edge['from'], 'to' => $edge['to'], 'condition' => $edge['condition']];
        }

        return $edges;
    }
}
