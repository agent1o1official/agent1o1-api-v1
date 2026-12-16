<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Data\Workflows\StepOptions;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunCompleted;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Services\Workflows\Validation\GraphValidator;
use App\Services\Workflows\WorkflowIo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Move a run through its pinned graph: start the entry steps, and after each step settles, create the steps it leads to.
 *
 * A step runs as soon as one connection into it is taken, and is recorded as
 * skipped once none can be any more, so branches can meet again in a plain
 * step. A Join Paths step waits until every branch feeding it has settled.
 * Creating a step is idempotent per run and key, so two branches reaching the
 * same step create it once, and deciding what a step leads to again is safe.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphEdge from Workflow
 */
final readonly class GraphAdvancer
{
    public const string JOIN_PATHS = 'join_paths';

    private const string FILTER = 'filter';

    private const array TERMINAL = [NodeRunStatus::Completed, NodeRunStatus::Failed, NodeRunStatus::Skipped, NodeRunStatus::Cancelled];

    public function __construct(private GraphValidator $validator) {}

    /**
     * Create and start the entry steps; a trigger-fired run starts at its own trigger and skips what only the others lead to.
     *
     * @param  Graph  $graph
     */
    public function startEntries(Run $run, array $graph): void
    {
        if ($run->status->isTerminal()) {
            return;
        }

        $created = DB::transaction(function () use ($run, $graph): array {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return [];
            }

            $entryKeys = GraphValidator::entryKeys(array_column($graph['nodes'], 'key'), $graph['edges']);

            if ($run->entry_node_key !== null && in_array($run->entry_node_key, $entryKeys, true)) {
                $entryKeys = $this->startFromTrigger($run, $run->entry_node_key, $entryKeys, $graph);
            }

            return $this->createPending($run, $entryKeys, $graph);
        });

        $this->dispatch($created);
        $this->finishIfDone($run);
    }

    /**
     * Create the steps a settled step leads to, skipping the branches it didn't take.
     *
     * @param  Graph  $graph
     */
    public function advance(Run $run, NodeRun $settled, array $graph): void
    {
        if ($run->status->isTerminal()) {
            return;
        }

        $created = DB::transaction(function () use ($run, $settled, $graph): array {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return [];
            }

            NodeRun::query()->whereKey($settled->id)->update(['pending_advance' => false]);

            return $this->createPending($run, $this->readyAfter($run, $settled->key, $graph), $graph);
        });

        $this->dispatch($created);
        $this->finishIfDone($run);
    }

    /** Complete the run once nothing is left in flight, under its lock so two branches can't both decide it. */
    public function finishIfDone(Run $run): void
    {
        $completed = DB::transaction(function () use ($run): ?Run {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return null;
            }

            $inFlight = $locked->nodeRuns()->where(fn (Builder $query): Builder => $query->whereNotIn('status', self::TERMINAL)->orWhere('pending_advance', true))->exists();

            if ($inFlight) {
                return null;
            }

            /** @var array<string, mixed> $outputs */
            $outputs = $locked->nodeRuns()->where('status', NodeRunStatus::Completed)->pluck('output', 'key')->all();
            $locked->forceFill(['status' => RunStatus::Completed, 'output' => WorkflowIo::runResult(RunGraph::of($locked), $outputs) ?? $outputs, 'finished_at' => now()])->save();

            return $locked;
        });

        if ($completed instanceof Run) {
            event(new RunCompleted($completed));
        }
    }

    /**
     * Keep the run's own trigger and the non-trigger entry steps, recording as skipped what only the other triggers lead to.
     *
     * @param  list<string>  $entryKeys
     * @param  Graph  $graph
     *
     * @return list<string>
     */
    private function startFromTrigger(Run $run, string $entryKey, array $entryKeys, array $graph): array
    {
        $active = array_values(array_filter($entryKeys, fn (string $key): bool => $key === $entryKey || ! $this->validator->isTriggerEntry(RunGraph::node($graph, $key))));
        $reachable = array_fill_keys($active, true);
        $queue = $active;

        while ($queue !== []) {
            $from = array_shift($queue);

            foreach ($graph['edges'] as $edge) {
                if ($edge['from'] === $from && ! isset($reachable[$edge['to']])) {
                    $reachable[$edge['to']] = true;
                    $queue[] = $edge['to'];
                }
            }
        }

        foreach ($graph['nodes'] as $node) {
            if (! isset($reachable[$node['key']])) {
                $this->createSkipped($run, $node['key'], $node['type']);
            }
        }

        return $active;
    }

    /**
     * Get the steps a settled step makes ready, recording as skipped those nothing can lead to any more, and on past them.
     *
     * @param  Graph  $graph
     *
     * @return list<string>
     */
    private function readyAfter(Run $run, string $settledKey, array $graph): array
    {
        $ready = [];
        $settled = [$settledKey];

        while ($settled !== []) {
            $from = array_shift($settled);

            foreach (array_unique(array_column(array_filter($graph['edges'], fn (array $edge): bool => $edge['from'] === $from), 'to')) as $key) {
                $readiness = $this->readiness($run, $key, $graph);

                if ($readiness === true) {
                    $ready[$key] = true;
                } elseif ($readiness === false && $this->createSkipped($run, $key, RunGraph::node($graph, $key)['type'])) {
                    $settled[] = $key;
                }
            }
        }

        return array_map(strval(...), array_keys($ready));
    }

    /**
     * Get whether a step runs (true), never will (false), or can't be told yet (null).
     *
     * A step that settled but hasn't moved the run on yet, such as a Delay still passing, hasn't reached this one.
     *
     * @param  Graph  $graph
     */
    private function readiness(Run $run, string $key, array $graph): ?bool
    {
        $incoming = array_values(array_filter($graph['edges'], fn (array $edge): bool => $edge['to'] === $key));
        $sources = $run->nodeRuns()->whereIn('key', array_unique(array_column($incoming, 'from')))->get()->keyBy('key');
        $isTaken = false;
        $isOpen = false;

        foreach ($incoming as $edge) {
            $source = $sources->get($edge['from']);

            if (! $source instanceof NodeRun || $source->pending_advance || ! in_array($source->status, self::TERMINAL, true)) {
                $isOpen = true;
            } elseif ($this->edgeMatches($edge, $source, $graph)) {
                $isTaken = true;
            }
        }

        if (RunGraph::node($graph, $key)['type'] === self::JOIN_PATHS) {
            return $isOpen ? null : $isTaken;
        }

        return $isTaken ? true : ($isOpen ? null : false);
    }

    /**
     * Determine whether a connection is taken: error connections on failure, plain ones on success, conditioned ones when the result matches.
     *
     * A plain connection is also taken past a failure the step is set to carry on from, and never from a Filter that didn't pass.
     *
     * @param  GraphEdge  $edge
     * @param  Graph  $graph
     */
    private function edgeMatches(array $edge, NodeRun $settled, array $graph): bool
    {
        $isError = $edge['condition'] === WorkflowEdge::ERROR_CONDITION;

        return match (true) {
            $settled->status === NodeRunStatus::Failed => $isError || ($edge['condition'] === null && RunGraph::carriesOn($graph, $settled->key)),
            $settled->status !== NodeRunStatus::Completed, $isError => false,
            $edge['condition'] === null => $settled->type !== self::FILTER || ($settled->output['passed'] ?? true) !== false,
            default => ($settled->output['result'] ?? null) === $edge['condition'],
        };
    }

    /**
     * Create the pending steps, with their retry settings; a step another branch already created is left alone.
     *
     * @param  list<string>  $keys
     * @param  Graph  $graph
     *
     * @return list<NodeRun>
     */
    private function createPending(Run $run, array $keys, array $graph): array
    {
        $created = [];

        foreach ($keys as $key) {
            $node = RunGraph::node($graph, $key);

            if ($node['type'] === '') {
                continue;
            }

            $options = StepOptions::fromNodeConfig($node['config']);

            try {
                $created[] = DB::transaction(fn (): NodeRun => $run->nodeRuns()->create([
                    'key' => $key,
                    'type' => $node['type'],
                    'input' => $run->input,
                    'max_attempts' => $options->maxAttempts,
                    'retry_delay_seconds' => $options->retryDelaySeconds,
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $created;
    }

    /** Record a step as skipped, unless it already exists. */
    private function createSkipped(Run $run, string $key, string $type): bool
    {
        try {
            DB::transaction(fn (): NodeRun => $run->nodeRuns()->create(['key' => $key, 'type' => $type, 'input' => $run->input, 'status' => NodeRunStatus::Skipped, 'finished_at' => now()]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Queue each created step, only after all of them exist, so a step finishing at once can't complete the run early.
     *
     * @param  list<NodeRun>  $created
     */
    private function dispatch(array $created): void
    {
        foreach ($created as $nodeRun) {
            dispatch(new ExecuteNodeJob($nodeRun->id));
        }
    }
}
