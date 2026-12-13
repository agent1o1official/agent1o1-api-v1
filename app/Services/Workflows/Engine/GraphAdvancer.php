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
 * Every step that can no longer run is recorded as skipped, so the run knows
 * when it is done. A Join Paths step waits until every branch feeding it has
 * settled. Creating a step is idempotent per run and key, so two branches
 * reaching the same step create it once.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphEdge from Workflow
 */
final readonly class GraphAdvancer
{
    public const string JOIN_PATHS = 'join_paths';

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

            $entryKeys = GraphValidator::entryKeys(array_column($graph['nodes'], 'key'), GraphValidator::adjacency($graph['edges']));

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
    public function advance(Run $run, NodeRun $settled, array $graph, bool $continueOnError = false): void
    {
        if ($run->status->isTerminal()) {
            return;
        }

        $created = DB::transaction(function () use ($run, $settled, $graph, $continueOnError): array {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return [];
            }

            $matched = [];
            $joinsMadeReady = [];

            foreach ($graph['edges'] as $edge) {
                if ($edge['from'] !== $settled->key) {
                    continue;
                }

                if ($this->edgeMatches($edge, $settled, $continueOnError)) {
                    $matched[] = $edge['to'];
                } else {
                    array_push($joinsMadeReady, ...$this->skip($run, $edge['to'], $graph));
                }
            }

            $ready = array_filter($matched, fn (string $key): bool => $this->joinReadiness($run, $key, $graph) === true);
            $created = $this->createPending($run, array_values(array_unique([...$ready, ...$joinsMadeReady])), $graph);

            NodeRun::query()->whereKey($settled->id)->update(['pending_advance' => false]);

            return $created;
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
     * Get whether a step may be created: a join waits (null) until every feeding branch settled, then runs if one arrived or is skipped.
     *
     * @param  Graph  $graph
     */
    private function joinReadiness(Run $run, string $key, array $graph): ?bool
    {
        if (RunGraph::node($graph, $key)['type'] !== self::JOIN_PATHS) {
            return true;
        }

        $incoming = array_values(array_filter($graph['edges'], fn (array $edge): bool => $edge['to'] === $key && $edge['condition'] !== WorkflowEdge::ERROR_CONDITION));

        if ($incoming === []) {
            return true;
        }

        $sourceKeys = array_values(array_unique(array_column($incoming, 'from')));
        $sources = $run->nodeRuns()->whereIn('key', $sourceKeys)->get()->keyBy('key');

        if ($sources->count() < count($sourceKeys) || $sources->contains(fn (NodeRun $source): bool => ! in_array($source->status, self::TERMINAL, true))) {
            return null;
        }

        foreach ($incoming as $edge) {
            $source = $sources->get($edge['from']);

            if ($source instanceof NodeRun && $source->status !== NodeRunStatus::Skipped && $this->edgeMatches($edge, $source)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a connection is taken: error connections on failure, plain ones on success, conditioned ones when the result matches.
     *
     * @param  GraphEdge  $edge
     */
    private function edgeMatches(array $edge, NodeRun $settled, bool $continueOnError = false): bool
    {
        $isError = $edge['condition'] === WorkflowEdge::ERROR_CONDITION;

        if ($settled->status === NodeRunStatus::Failed) {
            return $isError || ($continueOnError && $edge['condition'] === null);
        }

        if ($isError) {
            return false;
        }

        return $edge['condition'] === null || ($settled->output['result'] ?? null) === $edge['condition'];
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

    /**
     * Record a step and everything only it leads to as skipped, and get the joins this made ready.
     *
     * @param  Graph  $graph
     *
     * @return list<string>
     */
    private function skip(Run $run, string $key, array $graph): array
    {
        $type = RunGraph::node($graph, $key)['type'];

        if ($type === '') {
            return [];
        }

        if ($type === self::JOIN_PATHS) {
            $readiness = $this->joinReadiness($run, $key, $graph);

            if ($readiness !== false) {
                return $readiness === true ? [$key] : [];
            }
        }

        if (! $this->createSkipped($run, $key, $type)) {
            return [];
        }

        $ready = [];

        foreach ($graph['edges'] as $edge) {
            if ($edge['from'] === $key) {
                array_push($ready, ...$this->skip($run, $edge['to'], $graph));
            }
        }

        return $ready;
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
