<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Runs\RunCanceller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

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
    ) {}

    /**
     * Start the first items; an empty list completes at once.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $context
     */
    public function start(Run $run, NodeRun $nodeRun, array $config, array $context): void
    {
        $items = array_values(Cast::array(Arr::get($context, Cast::string($config['items_path'] ?? ''), [])));
        $child = Workflow::query()->where('workspace_id', $run->workspace_id)->find(Cast::string($config['workflow_id'] ?? ''));

        if (! $child instanceof Workflow || ! $child->isPublished()) {
            if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Failed, 'error' => 'The referenced sub-workflow does not exist or is not published.', 'finished_at' => now()])) {
                $this->failures->routeFailureOrFailRun($run, $nodeRun, RunGraph::of($run));
            }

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
            'max_concurrent' => max(1, Cast::int($config['max_concurrent'] ?? 1)),
            'on_item_error' => Cast::string($config['on_item_error'] ?? 'fail_fast') ?: 'fail_fast',
            'next_index' => 0,
            'results' => [],
            'errors' => [],
            'failed' => false,
        ]]);

        if ($started) {
            $this->releaseNext($nodeRun);
        }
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
            $workflow = Workflow::query()->findOrFail($claim['workflow_id']);
            $this->start->handle($workflow, ['item' => $claim['item'], 'index' => $claim['index']], triggerType: 'loop', parentNode: $nodeRun, loopIndex: $claim['index']);

            if (! NodeRun::query()->whereKey($nodeRun->id)->where('status', NodeRunStatus::Running)->exists()) {
                $this->canceller->cancelChildRunsOf($nodeRun);

                return;
            }
        }
    }

    /**
     * Claim the next item, if one is left and there is room.
     *
     * @return ?array{index: int, item: mixed, workflow_id: string}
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
            $next = Cast::int($state['next_index'] ?? 0);
            $inFlight = $next - count(Cast::array($state['results'] ?? [])) - count(Cast::array($state['errors'] ?? []));

            if ((bool) ($state['failed'] ?? false) || $inFlight >= Cast::int($state['max_concurrent'] ?? 1) || $next >= count($items)) {
                return null;
            }

            $state['next_index'] = $next + 1;
            $locked->forceFill(['state' => $state])->save();

            return ['index' => $next, 'item' => $items[$next], 'workflow_id' => Cast::string($state['workflow_id'] ?? '')];
        });
    }

    /** Settle the step from its items: failed when any failed unless set to continue. */
    private function finish(NodeRun $nodeRun, bool $onlyOnceSettled): void
    {
        $settled = DB::transaction(function () use ($nodeRun, $onlyOnceSettled): ?NodeRun {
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

            $locked->forceFill($failed
                ? ['status' => NodeRunStatus::Failed, 'error' => 'One or more loop items failed.', 'output' => $output, 'finished_at' => now()]
                : ['status' => NodeRunStatus::Completed, 'output' => $output, 'finished_at' => now()])->save();

            return $locked;
        });

        if (! $settled instanceof NodeRun) {
            return;
        }

        if ($settled->status === NodeRunStatus::Completed) {
            DispatchNextNodesJob::afterSettling($settled->run_id, $settled->id);

            return;
        }

        $this->failures->routeFailureOrFailRun($settled->run, $settled, RunGraph::of($settled->run));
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
