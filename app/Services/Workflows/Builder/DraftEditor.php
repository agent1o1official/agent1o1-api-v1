<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use App\Enums\Workflows\BuilderSessionStatus;
use App\Exceptions\Workflows\BuilderConflict;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderDraftVersion;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Every change to a builder draft, from the agent's tools and the canvas, each saved with a snapshot to undo to.
 *
 * A rejected edit throws InvalidArgumentException with a message the agent can
 * act on. A write lands only while the lock version it read is still current,
 * so the agent and the canvas can't overwrite each other's edits.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 */
final readonly class DraftEditor
{
    private const array CHILD_WORKFLOW_TYPES = ['subflow', 'loop'];

    private const array ENGINE_TYPES = ['human_approval', 'wait', 'subflow', 'loop', 'join_paths'];

    public function __construct(
        private NodeRegistry $nodes,
        private GraphValidator $validator,
    ) {}

    /**
     * Add a step.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws BuilderConflict
     */
    public function addNode(WorkflowBuilderSession $session, string $key, string $type, array $config = [], ?User $by = null): void
    {
        $graph = $session->currentGraph();

        if (in_array($key, array_column($graph['nodes'], 'key'), true)) {
            throw new InvalidArgumentException("Node [{$key}] already exists.");
        }

        $node = ['key' => $key, 'type' => $type, 'config' => $config, 'position' => null];
        $this->assertValid($session, $node);
        $graph['nodes'][] = $node;

        $this->apply($session, $graph, $by, "Added node {$key}");
    }

    /**
     * Merge config into a step and delete the named fields.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $removeFields
     *
     * @throws BuilderConflict
     */
    public function updateNode(WorkflowBuilderSession $session, string $key, array $config, array $removeFields = [], ?User $by = null): void
    {
        if ($config === [] && $removeFields === []) {
            throw new InvalidArgumentException('Nothing to update: pass config fields to set or fields to remove.');
        }

        if (($both = array_intersect($removeFields, array_keys($config))) !== []) {
            throw new InvalidArgumentException("A field can't be both set and removed: ".implode(', ', $both).'.');
        }

        $graph = $session->currentGraph();
        $index = array_search($key, array_column($graph['nodes'], 'key'), true);

        if ($index === false) {
            throw new InvalidArgumentException("Node [{$key}] was not found.");
        }

        $node = $graph['nodes'][$index];
        $node['config'] = array_diff_key([...$node['config'], ...$config], array_flip($removeFields));
        $this->assertValid($session, $node);
        $graph['nodes'][$index] = $node;

        $this->apply($session, $graph, $by, "Updated node {$key}");
    }

    /**
     * Remove a step and its connections.
     *
     * @throws BuilderConflict
     */
    public function removeNode(WorkflowBuilderSession $session, string $key, ?User $by = null): void
    {
        $graph = $session->currentGraph();

        if (! in_array($key, array_column($graph['nodes'], 'key'), true)) {
            throw new InvalidArgumentException("Node [{$key}] was not found.");
        }

        $graph['nodes'] = array_values(array_filter($graph['nodes'], fn (array $node): bool => $node['key'] !== $key));
        $graph['edges'] = array_values(array_filter($graph['edges'], fn (array $edge): bool => $edge['from'] !== $key && $edge['to'] !== $key));

        $this->apply($session, $graph, $by, "Removed node {$key}");
    }

    /**
     * Connect two steps.
     *
     * @throws BuilderConflict
     */
    public function connect(WorkflowBuilderSession $session, string $from, string $to, ?string $condition = null, ?User $by = null): void
    {
        $graph = $session->currentGraph();
        $keys = array_column($graph['nodes'], 'key');

        if (! in_array($from, $keys, true) || ! in_array($to, $keys, true)) {
            throw new InvalidArgumentException('Both nodes must exist in the draft before they can be connected.');
        }

        foreach ($graph['edges'] as $edge) {
            if ($edge['from'] === $from && $edge['to'] === $to && $edge['condition'] === $condition) {
                throw new InvalidArgumentException("[{$from}] is already connected to [{$to}] with that condition.");
            }
        }

        $graph['edges'][] = ['from' => $from, 'to' => $to, 'condition' => $condition];

        $this->apply($session, $graph, $by, "Connected {$from} → {$to}");
    }

    /**
     * Remove the connections from one step to another: all of them, or with onlyCondition just the one with that condition.
     *
     * @throws BuilderConflict
     */
    public function disconnect(WorkflowBuilderSession $session, string $from, string $to, ?string $condition = null, bool $onlyCondition = false, ?User $by = null): void
    {
        $graph = $session->currentGraph();
        $count = count($graph['edges']);
        $graph['edges'] = array_values(array_filter($graph['edges'], fn (array $edge): bool => ! ($edge['from'] === $from && $edge['to'] === $to && (! $onlyCondition || $edge['condition'] === $condition))));

        if (count($graph['edges']) === $count) {
            throw new InvalidArgumentException($onlyCondition ? "There is no edge from [{$from}] to [{$to}] with that condition." : "There is no edge from [{$from}] to [{$to}].");
        }

        $this->apply($session, $graph, $by, "Disconnected {$from} → {$to}");
    }

    /**
     * Replace the draft with the canvas's copy, refused when the canvas hasn't seen the latest edits.
     *
     * A step the canvas carries over unchanged keeps its type even if the
     * catalogue no longer knows it; a new or retyped step must be known.
     *
     * @param  array{nodes: list<array{key: string, type: string, config?: ?array<string, mixed>, position?: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition?: ?string}>}  $graph
     *
     * @throws BuilderConflict
     */
    public function replace(WorkflowBuilderSession $session, array $graph, int $expectedLockVersion, ?User $by = null): void
    {
        if ($expectedLockVersion !== $session->draft_lock_version) {
            throw BuilderConflict::staleDraft();
        }

        $nodes = array_map(fn (array $node): array => ['key' => $node['key'], 'type' => $node['type'], 'config' => $node['config'] ?? [], 'position' => $node['position'] ?? null], $graph['nodes']);
        $edges = GraphValidator::uniqueEdges(array_map(fn (array $edge): array => ['from' => $edge['from'], 'to' => $edge['to'], 'condition' => $edge['condition'] ?? null], $graph['edges']));
        $issues = $this->validator->structuralIssues($nodes, $edges);

        if ($issues !== []) {
            throw new InvalidArgumentException(implode(' ', GraphValidator::texts($issues)));
        }

        $current = array_column($session->currentGraph()['nodes'], 'type', 'key');

        foreach ($nodes as $node) {
            $this->assertValid($session, $node, requireKnownType: ($current[$node['key']] ?? null) !== $node['type'], requireFields: false);
        }

        $this->apply($session, ['nodes' => $nodes, 'edges' => $edges], $by, 'Synced from canvas');
    }

    /**
     * Roll the draft back to a snapshot; the restore is itself undoable.
     *
     * @throws BuilderConflict
     */
    public function restore(WorkflowBuilderSession $session, WorkflowBuilderDraftVersion $version, ?User $by = null, ?int $expectedLockVersion = null): void
    {
        if ($expectedLockVersion !== null && $expectedLockVersion !== $session->draft_lock_version) {
            throw BuilderConflict::staleDraft();
        }

        $this->apply($session, $version->graph_snapshot, $by, 'Restored '.($version->label ?? 'version from '.$version->created_at?->format('M j, H:i')));
    }

    /**
     * Seed the draft without a lock check, as when a session opens on a workflow.
     *
     * @param  Graph  $graph
     *
     * @throws BuilderConflict
     */
    public function seed(WorkflowBuilderSession $session, array $graph, ?User $by, string $label): void
    {
        $this->apply($session, $graph, $by, $label);
    }

    /**
     * Refuse a step whose type is unknown or whose config doesn't fit, and a child workflow that can't run.
     *
     * @param  GraphNode  $node
     */
    private function assertValid(WorkflowBuilderSession $session, array $node, bool $requireKnownType = true, bool $requireFields = true): void
    {
        if (! $this->nodes->has($node['type'])) {
            if ($requireKnownType) {
                throw new InvalidArgumentException("There is no node for type [{$node['type']}]. Use list_available_nodes to see valid types.");
            }

            return;
        }

        $issues = $this->validator->configIssues([$node], $requireFields);

        if ($issues !== []) {
            throw new InvalidArgumentException("Node '{$node['key']}': ".implode(' ', GraphValidator::texts($issues)));
        }

        if (in_array($node['type'], self::ENGINE_TYPES, true) && array_key_exists('_loop', $node['config'])) {
            throw new InvalidArgumentException("Node '{$node['key']}': loop mode (_loop) isn't supported on flow-logic nodes.");
        }

        if ($requireFields && in_array($node['type'], self::CHILD_WORKFLOW_TYPES, true)) {
            $this->assertRunnableChild($session, $node['key'], $node['config']['workflow_id'] ?? null);
        }
    }

    /** Refuse a child workflow that isn't a published workflow of the workspace, or is the session's own. */
    private function assertRunnableChild(WorkflowBuilderSession $session, string $key, mixed $workflowId): void
    {
        if (! is_string($workflowId) || ! Str::isUuid($workflowId)) {
            throw new InvalidArgumentException("Node '{$key}': set workflow_id to a published workflow's id from list_workflows.");
        }

        if ($workflowId === $session->workflow_id) {
            throw new InvalidArgumentException("Node '{$key}': a workflow can't run itself as a child workflow.");
        }

        $child = Workflow::query()->whereKey($workflowId)->where('workspace_id', $session->workspace_id)->first();

        if (! $child instanceof Workflow) {
            throw new InvalidArgumentException("Node '{$key}': there is no workflow [{$workflowId}] in this workspace. Use list_workflows to find one.");
        }

        if (! $child->isPublished()) {
            throw new InvalidArgumentException("Node '{$key}': workflow [{$child->name}] isn't published yet, so it can't run as a child workflow.");
        }
    }

    /**
     * Save the graph as the draft and a labelled snapshot, while the lock version read is still current.
     *
     * @param  Graph  $graph
     *
     * @throws BuilderConflict
     */
    private function apply(WorkflowBuilderSession $session, array $graph, ?User $by, string $label): void
    {
        $next = $session->draft_lock_version + 1;

        DB::transaction(function () use ($session, $graph, $by, $label, $next): void {
            $updated = WorkflowBuilderSession::query()
                ->whereKey($session->id)
                ->where('draft_lock_version', $session->draft_lock_version)
                ->whereNot('status', BuilderSessionStatus::Archived)
                ->update(['draft_graph' => json_encode($graph, JSON_THROW_ON_ERROR), 'draft_lock_version' => $next, 'last_activity_at' => now(), 'updated_at' => now()]);

            if ($updated === 0) {
                throw WorkflowBuilderSession::query()->whereKey($session->id)->value('status') === BuilderSessionStatus::Archived->value
                    ? BuilderConflict::archived()
                    : BuilderConflict::staleDraft();
            }

            $session->draftVersions()->create(['triggered_by' => $by?->id, 'graph_snapshot' => $graph, 'label' => $label]);

            $stale = $session->draftVersions()->latest()->latest('id')->skip(WorkflowBuilderSession::MAX_DRAFT_VERSIONS)->take(500)->pluck('id');

            if ($stale->isNotEmpty()) {
                WorkflowBuilderDraftVersion::query()->whereKey($stale->all())->delete();
            }
        });

        $session->forceFill(['draft_graph' => $graph, 'draft_lock_version' => $next, 'last_activity_at' => now()])->syncOriginal();
    }
}
