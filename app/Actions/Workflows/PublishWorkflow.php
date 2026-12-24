<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Enums\Workflows\WorkflowStatus;
use App\Events\Workflows\WorkflowPublished;
use App\Exceptions\Workflows\PublishReviewRefused;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\LoopModeCompiler;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Support\Facades\DB;

/**
 * Snapshot a workflow's graph as its next version and make it live, after the full validation.
 *
 * @phpstan-import-type Graph from Workflow
 */
final readonly class PublishWorkflow
{
    public function __construct(
        private GraphValidator $validator,
        private LoopModeCompiler $loopMode,
    ) {}

    /**
     * Publish the draft, unless the workspace reviews changes first.
     *
     * @throws WorkflowInvalid
     * @throws PublishReviewRefused
     */
    public function handle(Workflow $workflow, ?string $notes = null, ?User $publisher = null): WorkflowVersion
    {
        if (! $workflow->is_internal && $workflow->workspace->requiresPublishApproval()) {
            throw new PublishReviewRefused('This workspace reviews changes before they go live. Ask for a review instead.');
        }

        return DB::transaction(function () use ($workflow, $notes, $publisher): WorkflowVersion {
            Workflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();

            return $this->publishGraph($workflow, $workflow->draftGraph(), $workflow->editorGraph(), $notes, $publisher);
        });
    }

    /**
     * Publish a given graph, such as the copy a reviewer approved.
     *
     * Two publishes at once can't both take the same version number: the read
     * is locked, and a clash on the first publish is retried once.
     *
     * @param  Graph  $graph
     * @param  Graph  $editorGraph
     *
     * @throws WorkflowInvalid
     */
    public function publishGraph(Workflow $workflow, array $graph, array $editorGraph, ?string $notes = null, ?User $publisher = null): WorkflowVersion
    {
        $issues = $this->validator->issues($graph['nodes'], $graph['edges'], $workflow->workspace_id, $workflow->id);

        if ($issues !== []) {
            throw new WorkflowInvalid($issues);
        }

        $previousNodes = Cast::rows($workflow->currentVersion->graph['nodes'] ?? []);

        return DB::transaction(function () use ($workflow, $graph, $editorGraph, $notes, $publisher, $previousNodes): WorkflowVersion {
            Workflow::query()->whereKey($workflow->id)->lockForUpdate()->first();
            $runnable = ['nodes' => $this->compiledNodes($workflow, $graph), 'edges' => $graph['edges']];
            $version = $workflow->versions()->create([
                'version' => Cast::int($workflow->versions()->max('version')) + 1,
                'graph' => $runnable,
                'editor_graph' => $editorGraph,
                'notes' => $notes,
                'published_by' => $publisher?->id,
            ]);

            $workflow->forceFill(['current_version_id' => $version->id, 'has_unpublished_changes' => false, 'status' => WorkflowStatus::Published])->save();

            event(new WorkflowPublished($workflow, $version, $publisher, $previousNodes));

            return $version;
        });
    }

    /**
     * Compile the graph's steps into what runs, loop children included.
     *
     * @param  Graph  $graph
     *
     * @return list<array<string, mixed>>
     *
     * @throws WorkflowInvalid
     */
    private function compiledNodes(Workflow $workflow, array $graph): array
    {
        return $this->loopMode->compile($workflow, array_map(fn (array $node): array => [
            'key' => $node['key'],
            'type' => $node['type'],
            'config' => $node['config'],
            ...(array_key_exists('pinned_data', $node) ? ['pinned_data' => $node['pinned_data']] : []),
        ], $graph['nodes']));
    }
}
