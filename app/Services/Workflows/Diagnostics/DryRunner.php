<?php

declare(strict_types=1);

namespace App\Services\Workflows\Diagnostics;

use App\Data\Workflows\ValidationIssue;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\InputsOutputs\WorkflowInputNode;
use App\Services\Integrations\Nodes\InputsOutputs\WorkflowOutputNode;
use App\Services\Integrations\Templates\TemplatePaths;
use App\Services\Integrations\Templates\TemplateResolver;
use App\Services\Workflows\Templates\EditorMetadata;
use App\Services\Workflows\Validation\GraphValidator;
use App\Services\Workflows\WorkflowIo;

/**
 * Walk a graph without calling anything, to catch wiring mistakes before a run does.
 *
 * Each step's settings are filled from stand-in outputs of the steps before
 * it, shaped like their real ones when that's known from pinned data or the
 * workspace's past runs. A reference into a step whose shape isn't known
 * can't be judged, so it is listed as unverified rather than warned about.
 *
 * @phpstan-import-type Graph from Workflow
 *
 * @phpstan-type DryRun array{ok: bool, issues: list<string>, warnings: list<string>, findings: list<array{node_key: ?string, field: ?string, message: string}>, unverified: list<string>, steps: list<array{key: string, type: string, resolved_config: mixed, sample_output: ?array<string, mixed>}>}
 */
final readonly class DryRunner
{
    public function __construct(
        private GraphValidator $validator,
        private TemplateResolver $templates,
        private NodeOutputShapes $outputShapes,
        private OutputSchemaInferrer $inferrer,
    ) {}

    /**
     * Simulate the graph with the given input; an invalid graph returns its problems instead.
     *
     * @param  Graph  $graph
     * @param  array<string, mixed>  $input
     *
     * @return DryRun
     */
    public function run(array $graph, array $input = [], ?Workspace $workspace = null): array
    {
        $issues = GraphValidator::texts($this->validator->issues($graph['nodes'], $graph['edges']));

        if ($issues !== []) {
            return ['ok' => false, 'issues' => $issues, 'warnings' => [], 'findings' => [], 'unverified' => [], 'steps' => []];
        }

        $nodes = array_column($graph['nodes'], null, 'key');
        $inputs = array_map(fn (array $output): array => ['value' => $output['value'] ?? '<string>'], WorkflowIo::inputOutputs($graph, $input));
        $context = ['input' => $input, 'nodes' => $inputs];
        $unknownShapes = [];
        $findings = [...$this->alwaysAndOnErrorFindings($graph['edges']), ...$this->parallelFindings($graph)];
        $unverified = [];
        $steps = [];

        foreach ($this->order($graph) as $key) {
            $node = $nodes[$key];
            $config = EditorMetadata::strip($node['config']);

            foreach ($config as $field => $value) {
                foreach ($this->unresolvedPaths([$field => $value], $context) as $path) {
                    if (isset($config['_loop']) && preg_match('/^input\.(item|index)(\.|$)/', $path) === 1) {
                        continue;
                    }

                    $source = $this->referencedStep($path);

                    if ($source !== null && isset($unknownShapes[$source])) {
                        $unverified[] = "Node [{$key}] references [{$path}]; node [{$source}]'s output shape isn't known yet (it hasn't run or been pinned), so the field couldn't be checked.";

                        continue;
                    }

                    $findings[] = $source !== null && isset($context['nodes'][$source])
                        ? new ValidationIssue("Uses {{ {$path} }}, but step \"{$source}\" doesn't output that.", $key, $field, "Node [{$key}] references [{$path}], but node [{$source}] isn't known to output that. Known fields: ".(implode(', ', array_keys($context['nodes'][$source])) ?: 'none').'.')
                        : new ValidationIssue("Uses {{ {$path} }}, but no step before this one provides it.", $key, $field, "Node [{$key}] references [{$path}], which nothing provides at that point.");
                }
            }

            $output = match ($node['type']) {
                WorkflowInputNode::TYPE => $inputs[$key],
                WorkflowOutputNode::TYPE => ['value' => $this->templates->resolve($config['value'] ?? null, $context)],
                default => isset($config['_loop']) ? null : $this->sampleOutput($node, $workspace),
            };

            if ($output === null) {
                $unknownShapes[$key] = true;
            }

            $context['nodes'][$key] = $output ?? [];
            $steps[] = ['key' => $key, 'type' => $node['type'], 'resolved_config' => $this->templates->resolve($config, $context), 'sample_output' => $output];
        }

        $warnings = array_map(fn (ValidationIssue $finding): string => $finding->text(), $findings);

        return [
            'ok' => $warnings === [],
            'issues' => [],
            'warnings' => $warnings,
            'findings' => array_map(fn (ValidationIssue $finding): array => $finding->toArray(), $findings),
            'unverified' => $unverified,
            'steps' => $steps,
        ];
    }

    /**
     * Get the steps in the order a run reaches them, starting from the entry steps; steps a failure connection back up the graph holds back come last.
     *
     * @param  Graph  $graph
     *
     * @return list<string>
     */
    private function order(array $graph): array
    {
        $adjacency = GraphValidator::adjacency($graph['edges']);
        $inDegree = array_fill_keys(array_column($graph['nodes'], 'key'), 0);

        foreach ($adjacency as $targets) {
            foreach ($targets as $target) {
                $inDegree[$target]++;
            }
        }

        $queue = GraphValidator::entryKeys(array_column($graph['nodes'], 'key'), $graph['edges']);
        $order = [];

        while ($queue !== []) {
            $key = array_shift($queue);
            $order[] = $key;

            foreach ($adjacency[$key] ?? [] as $next) {
                if (--$inDegree[$next] === 0) {
                    $queue[] = $next;
                }
            }
        }

        foreach (array_column($graph['nodes'], 'key') as $key) {
            if (! in_array($key, $order, true)) {
                $order[] = $key;
            }
        }

        return $order;
    }

    /**
     * Get a stand-in output shaped like the step's real one, or null when the shape isn't known; routing steps always model their result.
     *
     * @param  array{type: string, pinned_data?: ?array<string, mixed>}  $node
     *
     * @return ?array<string, mixed>
     */
    private function sampleOutput(array $node, ?Workspace $workspace): ?array
    {
        $pinned = $node['pinned_data'] ?? null;

        $shaped = match (true) {
            is_array($pinned) && $pinned !== [] => $this->inferrer->placeholder($this->inferrer->infer([$pinned])),
            $node['type'] === 'human_approval' => ['approved' => true],
            $node['type'] === 'loop' => ['results' => [], 'errors' => []],
            $node['type'] === 'join_paths' => [],
            in_array($node['type'], ['wait', 'subflow'], true) => null,
            $workspace instanceof Workspace => $this->outputShapes->placeholderFor($workspace, $node['type']),
            default => null,
        };

        return in_array($node['type'], ['router', 'filter'], true) ? [...($shaped ?? []), 'result' => 'default'] : $shaped;
    }

    /**
     * Flag a pair joined both always and on error, which runs the error path on success too; valid, but rarely meant.
     *
     * @param  list<array{from: string, to: string, condition: ?string}>  $edges
     *
     * @return list<ValidationIssue>
     */
    private function alwaysAndOnErrorFindings(array $edges): array
    {
        $conditions = [];

        foreach ($edges as $edge) {
            $conditions["{$edge['from']}\0{$edge['to']}"][] = $edge['condition'];
        }

        $findings = [];

        foreach ($conditions as $pair => $pairConditions) {
            if (in_array(null, $pairConditions, true) && in_array(WorkflowEdge::ERROR_CONDITION, $pairConditions, true)) {
                [$from, $to] = explode("\0", $pair);
                $findings[] = new ValidationIssue("Connects to \"{$to}\" both always and on error, so \"{$to}\" also runs when this step succeeds.", $from, detail: "Node [{$from}] connects to [{$to}] both always and on error, so [{$to}] runs even when [{$from}] succeeds. Remove the unconditional edge if [{$to}] should only run when [{$from}] fails.");
            }
        }

        return $findings;
    }

    /**
     * Flag a plain step that branches running side by side lead into: it runs when the first arrives, without what the others bring.
     *
     * Branches that split at a Router, Switch or Filter, or on whether a step failed, never both arrive, so they are left alone.
     *
     * @param  Graph  $graph
     *
     * @return list<ValidationIssue>
     */
    private function parallelFindings(array $graph): array
    {
        $types = array_column($graph['nodes'], 'type', 'key');
        /** @var array<string, array<array-key, string>> $turns */
        $turns = [];
        $findings = [];

        foreach ($this->order($graph) as $key) {
            $arrivals = [];

            foreach ($graph['edges'] as $edge) {
                if ($edge['to'] === $key) {
                    $arrivals[] = [$edge['from'] => $edge['condition'] ?? ($types[$edge['from']] === 'filter' ? 'passed' : 'ok')] + ($turns[$edge['from']] ?? []);
                }
            }

            $turns[$key] = $arrivals === [] ? [] : array_intersect_assoc(...$arrivals);

            if ($types[$key] !== 'join_paths' && $this->anyTogether($arrivals)) {
                $findings[] = new ValidationIssue('Branches that run side by side meet here, so this step runs when the first one arrives, without the others\' results. Add a Merge Results step before it to wait for all of them.', $key, detail: "Node [{$key}] is reached by parallel branches and runs on the first to arrive. Put a join_paths node before it to wait for all.");
            }
        }

        return $findings;
    }

    /**
     * Determine whether two ways into a step can both be taken in one run: no step before them sent the run only one way.
     *
     * @param  list<array<array-key, string>>  $arrivals  the branch taken at each step on the way
     */
    private function anyTogether(array $arrivals): bool
    {
        foreach ($arrivals as $index => $first) {
            foreach (array_slice($arrivals, $index + 1) as $second) {
                if (array_diff_assoc(array_intersect_key($first, $second), $second) === [] && $first !== $second) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Get the step a nodes.<key> path reads from. */
    private function referencedStep(string $path): ?string
    {
        $segments = explode('.', $path);

        return $segments[0] === 'nodes' && isset($segments[1]) ? $segments[1] : null;
    }

    /**
     * Get the template paths the simulated data can't supply, leaving out secrets, which a dry run never reads.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $context
     *
     * @return list<string>
     */
    private function unresolvedPaths(array $config, array $context): array
    {
        return array_values(array_filter(
            TemplatePaths::referencedIn($config),
            fn (string $path): bool => ! str_starts_with($path, 'secrets.') && ! str_starts_with($path, 'vars.') && data_get($context, $path) === null,
        ));
    }
}
