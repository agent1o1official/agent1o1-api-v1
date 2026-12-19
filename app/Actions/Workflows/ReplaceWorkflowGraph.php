<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Exceptions\Workflows\WorkflowGraphConflict;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Support\Facades\DB;

/**
 * Save a workflow's draft graph, as the canvas autosaves it.
 *
 * Only what makes a graph unstorable and wrongly typed settings are refused,
 * since a draft may be mid-edit. Rows are matched by step key, so an
 * unchanged step costs nothing and keeps its id. A save from a stale copy is
 * refused when the caller says which version it loaded.
 *
 * @phpstan-import-type GraphEdge from Workflow
 */
final readonly class ReplaceWorkflowGraph
{
    public function __construct(private GraphValidator $validator) {}

    /**
     * Replace the draft and bump its version.
     *
     * @param  array{nodes?: list<array{key: string, type: string, config?: ?array<string, mixed>, position?: ?array<string, mixed>}>, edges?: list<array{from: string, to: string, condition?: ?string}>}  $graph
     *
     * @throws WorkflowInvalid
     * @throws WorkflowGraphConflict
     */
    public function handle(Workflow $workflow, array $graph, ?int $expectedVersion = null): void
    {
        $nodes = array_map(fn (array $node): array => ['key' => $node['key'], 'type' => $node['type'], 'config' => $node['config'] ?? [], 'position' => $node['position'] ?? null], $graph['nodes'] ?? []);
        $edges = GraphValidator::uniqueEdges(array_map(fn (array $edge): array => ['from' => $edge['from'], 'to' => $edge['to'], 'condition' => $edge['condition'] ?? null], $graph['edges'] ?? []));

        $issues = $this->validator->structuralIssues($nodes, $edges) ?: $this->validator->configIssues($nodes, requireFields: false);

        if ($issues !== []) {
            throw new WorkflowInvalid($issues);
        }

        DB::transaction(function () use ($workflow, $nodes, $edges, $expectedVersion): void {
            $current = Cast::int(Workflow::query()->whereKey($workflow->id)->lockForUpdate()->value('graph_version'));

            if ($expectedVersion !== null && $expectedVersion !== $current) {
                throw new WorkflowGraphConflict($current);
            }

            $this->syncEdges($workflow, $edges, $this->syncNodes($workflow, $nodes));

            $workflow->forceFill(['has_unpublished_changes' => true, 'graph_version' => $current + 1])->save();
        });
    }

    /**
     * Delete the steps that are gone, update the changed ones, add the new ones; a step whose type changed loses its pin.
     *
     * @param  list<array{key: string, type: string, config: array<string, mixed>, position: ?array<string, mixed>}>  $nodes
     *
     * @return array<string, string> step ids by key
     */
    private function syncNodes(Workflow $workflow, array $nodes): array
    {
        $existing = $workflow->nodes()->get()->keyBy('key');
        $keys = array_column($nodes, 'key');
        $removed = $existing->reject(fn (WorkflowNode $node): bool => in_array($node->key, $keys, true))->modelKeys();

        if ($removed !== []) {
            $workflow->nodes()->whereKey($removed)->delete();
        }

        $ids = [];

        foreach ($nodes as $node) {
            $row = $existing->get($node['key']);

            if ($row === null) {
                $ids[$node['key']] = $workflow->nodes()->create($node)->id;

                continue;
            }

            $row->fill(['type' => $node['type'], 'config' => $node['config'], 'position' => $node['position']]);

            if ($row->isDirty('type')) {
                $row->forceFill(['pinned_data' => null, 'pinned_at' => null, 'pinned_by' => null]);
            }

            $row->save();
            $ids[$node['key']] = $row->id;
        }

        return $ids;
    }

    /**
     * Keep, delete or add each connection, identified by its two ends and condition.
     *
     * @param  list<GraphEdge>  $edges
     * @param  array<string, string>  $ids
     */
    private function syncEdges(Workflow $workflow, array $edges, array $ids): void
    {
        $wanted = [];

        foreach ($edges as $edge) {
            $wanted[json_encode([$ids[$edge['from']], $ids[$edge['to']], $edge['condition']], JSON_THROW_ON_ERROR)] = [$ids[$edge['from']], $ids[$edge['to']], $edge['condition']];
        }

        $stale = [];

        foreach ($workflow->edges()->get() as $row) {
            $key = json_encode([$row->from_node_id, $row->to_node_id, $row->condition], JSON_THROW_ON_ERROR);

            if (array_key_exists($key, $wanted)) {
                unset($wanted[$key]);
            } else {
                $stale[] = $row->id;
            }
        }

        if ($stale !== []) {
            $workflow->edges()->whereKey($stale)->delete();
        }

        foreach ($wanted as [$from, $to, $condition]) {
            $workflow->edges()->create(['from_node_id' => $from, 'to_node_id' => $to, 'condition' => $condition]);
        }
    }
}
