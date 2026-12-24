<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Contracts\Integrations\HandledByEngine;
use App\Data\Workflows\StepOptions;
use App\Data\Workflows\ValidationIssue;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\Str;

/**
 * Turn a step with loop mode on (_loop in its settings) into a Loop step over a hidden one-step child workflow.
 *
 * The child is kept in step with the step on every publish and is never
 * listed; the canvas keeps showing the step as written.
 *
 * @phpstan-import-type GraphNode from Workflow
 */
final readonly class LoopModeCompiler
{
    private const array ON_ITEM_ERROR = ['fail_fast', 'continue', 'collect_errors'];

    public function __construct(
        private NodeRegistry $nodes,
        private ReplaceWorkflowGraph $replaceGraph,
    ) {}

    /**
     * Compile the steps with loop mode on.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<GraphNode>
     *
     * @throws WorkflowInvalid
     */
    public function compile(Workflow $workflow, array $nodes): array
    {
        $issues = $this->issues($nodes);

        if ($issues !== []) {
            throw new WorkflowInvalid($issues);
        }

        $compiled = [];

        foreach ($nodes as $node) {
            $loop = $node['config']['_loop'] ?? null;

            if (! is_array($loop)) {
                $compiled[] = $node;

                continue;
            }

            [$child, $version] = $this->syncChild($workflow, $node);

            // Carrying on belongs to the loop: left on the child, a failed item would count as a success.
            $carriesOn = StepOptions::fromNodeConfig($node['config'])->continueOnError;

            $compiled[] = ['key' => $node['key'], 'type' => 'loop', 'config' => [
                ...$carriesOn ? ['_options' => ['continue_on_error' => true]] : [],
                'items_path' => Cast::string($loop['items_path'] ?? ''),
                'workflow_id' => $child->id,
                'workflow_version_id' => $version->id,
                'max_concurrent' => max(1, Cast::int($loop['max_concurrent'] ?? 1)),
                'on_item_error' => Cast::string($loop['on_item_error'] ?? 'fail_fast') ?: 'fail_fast',
            ]];
        }

        return $compiled;
    }

    /**
     * Find loop mode settings that can't work.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    public function issues(array $nodes): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if (! array_key_exists('_loop', $node['config'])) {
                continue;
            }

            $loop = $node['config']['_loop'];
            $key = $node['key'];

            $problem = match (true) {
                ! is_array($loop) => 'Loop mode settings must be an object.',
                ! $this->nodes->has($node['type']) || $this->nodes->resolve($node['type']) instanceof HandledByEngine => "Loop mode isn't supported on flow steps.",
                Cast::string($loop['items_path'] ?? '') === '' => 'Loop mode needs a list to loop over.',
                ! in_array($loop['on_item_error'] ?? 'fail_fast', self::ON_ITEM_ERROR, true) => 'Pick what happens when an item fails: '.implode(', ', self::ON_ITEM_ERROR).'.',
                default => null,
            };

            if ($problem !== null) {
                $issues[] = new ValidationIssue($problem, $key, '_loop', "Node '{$key}': {$problem}");
            }
        }

        return $issues;
    }

    /**
     * Keep the hidden child workflow holding just this step, published, and get the version the loop is pinned to.
     *
     * @param  GraphNode  $node
     *
     * @return array{Workflow, WorkflowVersion}
     */
    private function syncChild(Workflow $workflow, array $node): array
    {
        $child = Workflow::query()->firstOrCreate(
            ['workspace_id' => $workflow->workspace_id, 'slug' => Str::slug("loop-{$workflow->id}-{$node['key']}")],
            ['name' => "[Loop] {$workflow->name} → {$node['key']}", 'is_internal' => true, 'created_by' => $workflow->created_by],
        );

        $config = $node['config'];
        unset($config['_loop']);

        if (is_array($config['_options'] ?? null)) {
            unset($config['_options']['continue_on_error']);
        }

        $this->replaceGraph->handle($child, ['nodes' => [['key' => 'item', 'type' => $node['type'], 'config' => $config]], 'edges' => []]);
        $version = resolve(PublishWorkflow::class)->handle($child);

        return [$child, $version];
    }
}
