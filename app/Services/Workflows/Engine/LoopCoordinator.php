<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowJobLost;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Templates\TemplatePaths;
use App\Services\Runs\RunCanceller;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Run a child workflow once per item for a Loop step, a few at a time, and settle the step when every item has.
 *
 * Progress lives in the step's state, changed under its row lock, so items
 * finishing together each claim the next one exactly once.
 */
final readonly class LoopCoordinator
{
    public function __construct(
        private StartWorkflowRun $start,
        private StepFailureHandler $failures,
        private RunCanceller $canceller,
        private Nesting $nesting,
    ) {}

    /**
     * Start the first items; an empty list completes at once.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $context
     */
    public function start(Run $run, NodeRun $nodeRun, array $config, array $context): void
    {
        if ($nodeRun->attempt > 1 && Cast::array($nodeRun->state['items'] ?? []) !== []) {
            $this->restart($nodeRun);

            return;
        }

        $child = Workflow::query()->where('workspace_id', $run->workspace_id)->find(Cast::string($config['workflow_id'] ?? ''));
        $items = $this->items($config['items_path'] ?? null, $context);
        $versionId = Cast::string($config['workflow_version_id'] ?? '');
        $limit = config()->integer('workflows.max_loop_items');
        $problem = match (true) {
            ! $child instanceof Workflow || ! $child->isPublished() => 'The referenced sub-workflow does not exist or is not published.',
            // The setting is free text, so another workflow's or workspace's version must never be run.
            $versionId !== '' && (! Str::isUuid($versionId) || ! $child->versions()->whereKey($versionId)->exists()) => 'The referenced sub-workflow version does not exist.',
            $items === null => 'There is no list to loop over'.(is_string($config['items_path'] ?? null) && $config['items_path'] !== '' ? " at \"{$config['items_path']}\"" : '').'. Check the path, such as nodes.fetch.rows.',
            count($items) > $limit => 'This list has '.count($items)." items, and a loop can take up to {$limit}. Split it into smaller lists.",
            default => $this->nesting->problem($run, $child),
        };

        if ($problem !== null || ! $child instanceof Workflow || $items === null) {
            $this->failures->fail($run, $nodeRun, RunGraph::of($run), $problem, mayRetry: false);

            return;
        }

        if ($items === []) {
            if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Completed, 'output' => ['results' => [], 'errors' => []], 'finished_at' => now()])) {
                DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id);
            }

            return;
        }

        $started = $nodeRun->transitionFrom([NodeRunStatus::Running], ['state' => [
            'items' => $items,
            'workflow_id' => $child->id,
            'workflow_version_id' => $versionId === '' ? null : $versionId,
            'max_concurrent' => max(1, Cast::int($config['max_concurrent'] ?? 1)),
            'on_item_error' => Cast::string($config['on_item_error'] ?? 'fail_fast') ?: 'fail_fast',
            'queue' => array_keys($items),
            'started' => 0,
            'results' => [],
            'errors' => [],
            'failed' => false,
        ]]);

        if ($started) {
            $this->releaseNext($nodeRun);
        }
    }

    /** Carry a loop on whose items finished, or were never started, while the jobs to tell it were lost. */
    public function recover(NodeRun $nodeRun): void
    {
        $state = Cast::array($nodeRun->state);

        if (Cast::array($state['items'] ?? []) === []) {
            $this->failures->fail($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), WorkflowJobLost::step()->getMessage());

            return;
        }

        $children = $nodeRun->childRuns()->where('created_at', '>=', $nodeRun->started_at)->get()->keyBy('loop_index');
        $known = Cast::array($state['results'] ?? []) + Cast::array($state['errors'] ?? []);

        foreach ($children as $index => $child) {
            if ($child->status->isTerminal() && ! array_key_exists($index, $known)) {
                $this->resume($child, $nodeRun);
            }
        }

        $this->requeue($nodeRun, fn (array $state): array => array_filter(array_keys(Cast::array($state['items'] ?? [])), fn (int|string $index): bool => ! $children->has($index)));
        $this->releaseNext($nodeRun);
        $this->finish($nodeRun, onlyOnceSettled: true);
    }

    /** Run the items again that didn't succeed in the attempt before, keeping the results of those that did. */
    private function restart(NodeRun $nodeRun): void
    {
        $this->requeue($nodeRun, fn (array $state): array => array_keys(Cast::array($state['items'] ?? [])), forgetErrors: true);
        $this->releaseNext($nodeRun);
        $this->finish($nodeRun, onlyOnceSettled: true);
    }

    /**
     * Put items back in line, leaving out those that already have an outcome.
     *
     * @param  Closure(array<array-key, mixed>): array<int|string>  $candidates
     */
    private function requeue(NodeRun $nodeRun, Closure $candidates, bool $forgetErrors = false): void
    {
        DB::transaction(function () use ($nodeRun, $candidates, $forgetErrors): void {
            $locked = $this->lock($nodeRun);

            if (! $locked instanceof NodeRun) {
                return;
            }

            $state = Cast::array($locked->state);
            $state['errors'] = $forgetErrors ? [] : Cast::array($state['errors'] ?? []);
            $state['failed'] = ! $forgetErrors && (bool) ($state['failed'] ?? false);
            $settled = Cast::array($state['results'] ?? []) + $state['errors'];
            $state['queue'] = array_values(array_filter($candidates($state), fn (int|string $index): bool => ! array_key_exists($index, $settled)));
            $state['started'] = count(Cast::array($state['items'] ?? [])) - count($state['queue']);
            $locked->forceFill(['state' => $state])->save();
        });
    }

    /**
     * Get the list to loop over, from a path into the run or a value already filled in; null when there is none.
     *
     * @param  array<string, mixed>  $context
     *
     * @return ?list<mixed>
     */
    private function items(mixed $path, array $context): ?array
    {
        $items = is_string($path) ? Arr::get($context, TemplatePaths::normalize($path)) : $path;

        return is_array($items) ? array_values($items) : null;
    }

    /** Record a finished item, start the next, and settle the step once all are in or one failed under fail-fast. */
    public function resume(Run $child, NodeRun $nodeRun): void
    {
        $recorded = DB::transaction(function () use ($child, $nodeRun): ?NodeRun {
            $locked = $this->lock($nodeRun);

            if (! $locked instanceof NodeRun) {
                return null;
            }

            $state = Cast::array($locked->state);
            $index = Cast::int($child->loop_index);

            if ($child->status === RunStatus::Completed) {
                $state['results'] = $this->recordAt(Cast::array($state['results'] ?? []), $index, $child->output);
            } else {
                $state['errors'] = $this->recordAt(Cast::array($state['errors'] ?? []), $index, $child->error);
                $state['failed'] = ($state['on_item_error'] ?? 'fail_fast') === 'fail_fast';
            }

            $locked->forceFill(['state' => $state])->save();

            return $locked;
        });

        if (! $recorded instanceof NodeRun) {
            return;
        }

        if ((bool) ($recorded->state['failed'] ?? false)) {
            $this->canceller->cancelChildRunsOf($recorded);
            $this->finish($recorded, onlyOnceSettled: false);

            return;
        }

        $this->releaseNext($recorded);
        $this->finish($recorded, onlyOnceSettled: true);
    }

    /** Start items while there is room under the concurrency limit. */
    private function releaseNext(NodeRun $nodeRun): void
    {
        while (($claim = $this->claimNext($nodeRun)) !== null) {
            $workflow = Workflow::query()->find($claim['workflow_id']);

            // It can be trashed while the loop runs; throwing here would leave the loop running for ever.
            if (! $workflow instanceof Workflow || ! $workflow->isPublished()) {
                $this->failures->fail($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), 'The referenced sub-workflow does not exist or is not published.', mayRetry: false);
                $this->canceller->cancelChildRunsOf($nodeRun);

                return;
            }

            $this->start->handle($workflow, ['item' => $claim['item'], 'index' => $claim['index']], triggerType: 'loop', parentNode: $nodeRun, loopIndex: $claim['index'], versionId: $claim['version_id']);

            if (! NodeRun::query()->whereKey($nodeRun->id)->where('status', NodeRunStatus::Running)->exists()) {
                $this->canceller->cancelChildRunsOf($nodeRun);

                return;
            }
        }
    }

    /**
     * Claim the next item, if one is left and there is room.
     *
     * @return ?array{index: int, item: mixed, workflow_id: string, version_id: ?string}
     */
    private function claimNext(NodeRun $nodeRun): ?array
    {
        return DB::transaction(function () use ($nodeRun): ?array {
            $locked = $this->lock($nodeRun);

            if (! $locked instanceof NodeRun) {
                return null;
            }

            $state = Cast::array($locked->state);
            $items = array_values(Cast::array($state['items'] ?? []));
            $queue = Cast::array($state['queue'] ?? []);
            $started = Cast::int($state['started'] ?? 0);
            $inFlight = $started - count(Cast::array($state['results'] ?? [])) - count(Cast::array($state['errors'] ?? []));

            if ((bool) ($state['failed'] ?? false) || $inFlight >= Cast::int($state['max_concurrent'] ?? 1) || $queue === []) {
                return null;
            }

            $next = Cast::int(array_shift($queue));
            $state['queue'] = $queue;
            $state['started'] = $started + 1;
            $locked->forceFill(['state' => $state])->save();

            return ['index' => $next, 'item' => $items[$next] ?? null, 'workflow_id' => Cast::string($state['workflow_id'] ?? ''), 'version_id' => is_string($state['workflow_version_id'] ?? null) ? $state['workflow_version_id'] : null];
        });
    }

    /** Settle the step from its items: failed when any failed unless set to continue. */
    private function finish(NodeRun $nodeRun, bool $onlyOnceSettled): void
    {
        $settled = DB::transaction(function () use ($nodeRun, $onlyOnceSettled): ?array {
            $locked = $this->lock($nodeRun);

            if (! $locked instanceof NodeRun) {
                return null;
            }

            $state = Cast::array($locked->state);
            $results = Cast::array($state['results'] ?? []);
            $errors = Cast::array($state['errors'] ?? []);

            if ($onlyOnceSettled && count($results) + count($errors) < count(Cast::array($state['items'] ?? []))) {
                return null;
            }

            ksort($results);
            ksort($errors);
            $output = ['results' => $results, 'errors' => $errors];
            $failed = $errors !== [] && ($state['on_item_error'] ?? 'fail_fast') !== 'continue';

            if ($failed) {
                return [$locked, $output];
            }

            $locked->forceFill(['status' => NodeRunStatus::Completed, 'output' => $output, 'finished_at' => now(), 'pending_advance' => true])->save();

            return [$locked, $output];
        });

        if ($settled === null) {
            return;
        }

        [$step, $output] = $settled;

        if ($step->status === NodeRunStatus::Completed) {
            DispatchNextNodesJob::afterSettling($step->run_id, $step->id);

            return;
        }

        $this->failures->fail($step->run, $step, RunGraph::of($step->run), 'One or more loop items failed.', attributes: ['output' => $output]);
    }

    /**
     * Record an item's outcome under its own index, whatever order the items finish in.
     *
     * @param  array<array-key, mixed>  $outcomes
     *
     * @return array<array-key, mixed>
     */
    private function recordAt(array $outcomes, int $index, mixed $outcome): array
    {
        $outcomes[$index] = $outcome;

        return $outcomes;
    }

    /** Lock the step, only while it is still running. */
    private function lock(NodeRun $nodeRun): ?NodeRun
    {
        $locked = NodeRun::query()->whereKey($nodeRun->id)->lockForUpdate()->first();

        return $locked?->status === NodeRunStatus::Running ? $locked : null;
    }
}
