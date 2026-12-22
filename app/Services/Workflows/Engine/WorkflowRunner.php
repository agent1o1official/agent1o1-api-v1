<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Actions\Approvals\RequestApproval;
use App\Contracts\Integrations\SendsToModel;
use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Approvals\NewApproval;
use App\Data\Integrations\NodeContext;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Integrations\StepAwaitsCallback;
use App\Exceptions\Workflows\InvalidNodeInput;
use App\Exceptions\Workflows\RunNotContinuable;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Approvals\Approval;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Approvals\ApprovalForm;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Integrations\Secrets\ResolvedSecrets;
use App\Services\Integrations\Secrets\SecretDestinations;
use App\Services\Integrations\Secrets\SecretRedactor;
use App\Services\Integrations\Secrets\SecretResolver;
use App\Services\Integrations\Templates\TemplateResolver;
use App\Services\Runs\RunBudget;
use App\Services\Workflows\Templates\EditorMetadata;
use App\Services\Workflows\Templates\ResolvedConfigCaster;
use App\Services\Workflows\WorkflowIo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Run one step of a workflow run, and settle the steps that wait on something outside the run.
 *
 * A step's settings are filled from the run's data first; secrets go into
 * the template data only, never to the node, and are scrubbed from what it
 * returns. Moving on after a step settles happens in its own job.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 */
final readonly class WorkflowRunner
{
    public const string DELAY = 'delay';

    public function __construct(
        private NodeRegistry $nodes,
        private StepFailureHandler $failures,
        private TemplateResolver $templates,
        private ResolvedConfigCaster $caster,
        private SecretResolver $secrets,
        private SecretRedactor $redactor,
        private SecretDestinations $destinations,
        private RunBudget $budget,
        private Breakpoints $breakpoints,
        private JoinResults $joins,
        private SubWorkflowCoordinator $subWorkflows,
        private LoopCoordinator $loops,
        private RequestApproval $requestApproval,
    ) {}

    /** Run a pending step, unless another worker has it or its run is over; a step continued from a breakpoint doesn't stop again. */
    public function executeStep(NodeRun $nodeRun, bool $pastBreakpoint = false): void
    {
        if ($nodeRun->status !== NodeRunStatus::Pending) {
            return;
        }

        $run = $nodeRun->run;

        if ($run->status->isTerminal()) {
            $nodeRun->transitionFrom([NodeRunStatus::Pending], ['status' => NodeRunStatus::Cancelled, 'finished_at' => now()]);

            return;
        }

        $graph = RunGraph::of($run);
        $node = RunGraph::node($graph, $nodeRun->key, $nodeRun->type);

        try {
            $context = $this->context($run, $nodeRun, $graph);
            $secrets = $this->secrets->forConfig($run->workspace_id, EditorMetadata::strip($node['config']));
            $config = Cast::array($this->templates->resolve(EditorMetadata::strip($node['config']), [...$context, ...$secrets->context()]));
        } catch (Throwable $e) {
            report($e);

            if ($nodeRun->transitionFrom([NodeRunStatus::Pending], ['status' => NodeRunStatus::Running, 'started_at' => now()])) {
                $this->failures->handle($run, $nodeRun, $graph, $e);
            }

            return;
        }

        if (! $pastBreakpoint && $this->breakpoints->shouldPause($run, $nodeRun)) {
            $this->breakpoints->pause($nodeRun, Cast::array($this->redactor->redact($config, $secrets->sensitiveValues())));

            return;
        }

        if (! $nodeRun->transitionFrom([NodeRunStatus::Pending], ['status' => NodeRunStatus::Running, 'started_at' => now()])) {
            return;
        }

        match ($nodeRun->type) {
            GraphAdvancer::JOIN_PATHS => $this->settle($run, $nodeRun, $this->joins->combine($run, $nodeRun->key, $graph, JoinResults::mode($config))),
            'human_approval' => $this->pauseForApproval($run, $nodeRun, $graph, Cast::array($this->redactor->redact($config, $secrets->sensitiveValues()))),
            'wait' => $this->pauseForWait($nodeRun, $config),
            'subflow' => $this->subWorkflows->start($run, $nodeRun, Cast::array($this->redactor->redact($config, $secrets->sensitiveValues()))),
            // The items path is quoted in the loop's error when it leads nowhere.
            'loop' => $this->loops->start($run, $nodeRun, [...$config, 'items_path' => $this->redactor->redact($config['items_path'] ?? null, $secrets->sensitiveValues())], $context),
            default => $this->executeNode($run, $nodeRun, $node, $config, $graph, $context, $secrets),
        };
    }

    /**
     * Settle a waiting step with the payload its one-time callback URL received.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ModelNotFoundException when the token is unknown, used or expired
     */
    public function resolveCallback(string $token, array $payload = []): NodeRun
    {
        $nodeRun = NodeRun::query()
            ->where('callback_token', $token)
            ->where('status', NodeRunStatus::AwaitingCallback)
            ->where(fn (Builder $query): Builder => $query->whereNull('callback_expires_at')->orWhere('callback_expires_at', '>', now()))
            ->firstOrFail();

        if (! $nodeRun->transitionFrom([NodeRunStatus::AwaitingCallback], ['status' => NodeRunStatus::Completed, 'output' => $payload, 'finished_at' => now(), 'callback_token' => null])) {
            throw (new ModelNotFoundException)->setModel(NodeRun::class);
        }

        DispatchNextNodesJob::afterSettling($nodeRun->run_id, $nodeRun->id);

        return $nodeRun;
    }

    /** Fail a waiting step whose work finished badly, retrying it or routing the failure as the step's error handling says. */
    public function failCallback(NodeRun $nodeRun, string $error): void
    {
        $this->failures->fail($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), mb_substr($error, 0, 2000), NodeRunStatus::AwaitingCallback);
    }

    /** Settle a waiting step past its deadline: carry on when it is set to, its template filled in first, otherwise fail it. */
    public function expireWait(NodeRun $nodeRun): void
    {
        if ($nodeRun->status !== NodeRunStatus::AwaitingCallback) {
            return;
        }

        $run = $nodeRun->run;
        $graph = RunGraph::of($run);

        $continue = $this->templates->resolve(RunGraph::node($graph, $nodeRun->key)['config']['continue_on_timeout'] ?? false, $this->context($run, $nodeRun, $graph));

        if (filter_var($continue, FILTER_VALIDATE_BOOL)) {
            if ($nodeRun->transitionFrom([NodeRunStatus::AwaitingCallback], ['status' => NodeRunStatus::Completed, 'output' => ['timed_out' => true], 'finished_at' => now(), 'callback_token' => null])) {
                DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id);
            }

            return;
        }

        $this->failures->fail($run, $nodeRun, $graph, 'Wait timed out.', NodeRunStatus::AwaitingCallback, mayRetry: false);
    }

    /** Carry on or fail the workflow step an approval was holding, once it is decided, expired or withdrawn. */
    public function resolveApproval(Approval $approval): void
    {
        $nodeRun = $approval->source === ApprovalSource::WorkflowStep ? $approval->nodeRun : null;

        if (! $nodeRun instanceof NodeRun || $nodeRun->status !== NodeRunStatus::AwaitingApproval) {
            return;
        }

        if ($approval->status === ApprovalStatus::Approved) {
            $output = array_filter([
                'approved' => true,
                'inputs' => ($approval->form['fields'] ?? []) === [] ? null : $approval->decision_inputs ?? [],
                'message' => $approval->decision_note,
            ], fn (mixed $value): bool => $value !== null);

            if ($nodeRun->transitionFrom([NodeRunStatus::AwaitingApproval], ['status' => NodeRunStatus::Completed, 'output' => $output, 'finished_at' => now()])) {
                DispatchNextNodesJob::afterSettling($nodeRun->run_id, $nodeRun->id);
            }

            return;
        }

        $reason = match ($approval->status) {
            ApprovalStatus::Expired => 'Approval expired.',
            ApprovalStatus::Withdrawn => 'Approval withdrawn.',
            default => 'Approval rejected.'.($approval->decision_note === null ? '' : " {$approval->decision_note}"),
        };

        if ($nodeRun->transitionFrom([NodeRunStatus::AwaitingApproval], ['status' => NodeRunStatus::Failed, 'error' => $reason, 'finished_at' => now()])) {
            $this->failures->routeFailureOrFailRun($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run));
        }
    }

    /** Hand a finished child run to the Loop or Sub-workflow step that started it. */
    public function resolveChildRun(Run $child): void
    {
        $parent = NodeRun::query()->find($child->parent_node_id);

        match ($parent?->type) {
            'subflow' => $this->subWorkflows->resume($child, $parent),
            'loop' => $this->loops->resume($child, $parent),
            default => null,
        };
    }

    /**
     * Carry a debug run on from where it stopped, to the next breakpoint or one step at a time.
     *
     * @throws RunNotContinuable
     */
    public function continueFromBreakpoint(Run $run, bool $stepThrough = false): int
    {
        return $this->breakpoints->resume($run, $stepThrough);
    }

    /**
     * Call the step's node and settle it; pinned data stands in only on a manual run, and a trigger step that started the run outputs its item.
     *
     * @param  GraphNode  $node
     * @param  array<string, mixed>  $config
     * @param  Graph  $graph
     * @param  array{input: array<string, mixed>, nodes: array<string, mixed>, run: array{id: string, trigger_type: string}}  $context
     */
    private function executeNode(Run $run, NodeRun $nodeRun, array $node, array $config, array $graph, array $context, ResolvedSecrets $secrets): void
    {
        $pinned = $node['pinned_data'] ?? null;

        if (is_array($pinned) && $run->trigger_type === 'manual') {
            $this->settle($run, $nodeRun, $pinned);

            return;
        }

        try {
            $secrets->assertComplete();
            $this->budget->assertWithin($run);

            $contract = $this->nodes->resolve($nodeRun->type);

            if ($contract instanceof SendsToModel && $secrets->sensitiveKeys !== []) {
                throw new InvalidNodeInput([SendsToModel::REFUSAL]);
            }

            $exposed = $this->destinations->exposed($contract, EditorMetadata::strip($node['config']), $secrets);

            if ($exposed !== []) {
                throw new InvalidNodeInput([SecretDestinations::refusal($exposed)]);
            }

            $typed = $this->caster->cast($contract->configSchema(), EditorMetadata::strip($node['config']), $config);

            $output = $contract instanceof SupportsTriggerMode && $run->entry_node_key === $nodeRun->key
                ? $context['input']
                : $contract->execute(new NodeContext($run->workspace_id, $run->triggered_by, $run->id, $context, $nodeRun->id), $typed);

            $output = Cast::array($this->redactor->redact($output, $secrets->sensitiveValues()));

            $this->settle($run, $nodeRun, $output, $nodeRun->type === self::DELAY ? Cast::int($output['seconds'] ?? 0) : 0);
        } catch (StepAwaitsCallback $waiting) {
            $nodeRun->transitionFrom([NodeRunStatus::Running], [
                'status' => NodeRunStatus::AwaitingCallback,
                'output' => $waiting->waitingOn,
                'callback_token' => Str::random(64),
                'callback_expires_at' => $waiting->timeoutSeconds === null ? null : now()->addSeconds($waiting->timeoutSeconds),
            ]);
        } catch (Throwable $e) {
            Log::warning('Workflow step failed.', ['run_id' => $run->id, 'node_key' => $nodeRun->key, 'node_type' => $nodeRun->type, 'attempt' => $nodeRun->attempt, 'error' => $this->redactor->redactString($e->getMessage(), $secrets->sensitiveValues())]);

            $this->failures->handle($run, $nodeRun, $graph, $e, $secrets->sensitiveValues());
        }
    }

    /**
     * Pause the step for a decision, fixing the form as it stands so editing the workflow can't change a decision already waiting.
     *
     * @param  Graph  $graph
     * @param  array<string, mixed>  $config
     */
    private function pauseForApproval(Run $run, NodeRun $nodeRun, array $graph, array $config): void
    {
        $title = trim(Cast::string($config['title'] ?? ''));
        $instructions = trim(Cast::string($config['instructions'] ?? ''));
        $fields = ApprovalForm::fields($config);
        $form = $title === '' && $instructions === '' && $fields === [] ? null : ['title' => $title === '' ? null : mb_substr($title, 0, 300), 'instructions' => $instructions === '' ? null : mb_substr($instructions, 0, 5000), 'fields' => $fields];

        try {
            // Together, so a step never waits for an approval that doesn't exist.
            DB::transaction(function () use ($run, $nodeRun, $title, $instructions, $form): void {
                if (! $nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::AwaitingApproval, 'output' => $form === null ? null : ['approval_form' => $form]])) {
                    return;
                }

                $this->requestApproval->handle(new NewApproval(
                    workspace: $run->workspace,
                    source: ApprovalSource::WorkflowStep,
                    title: $title !== '' ? $title : 'Approval needed to continue a workflow run',
                    summary: $instructions !== '' ? $instructions : null,
                    run: $run,
                    nodeRun: $nodeRun,
                    dedupeKey: "node_run:{$nodeRun->id}",
                    form: $form,
                ));
            });
        } catch (Throwable $e) {
            report($e);
            $this->failures->handle($run, $nodeRun->refresh(), $graph, $e);
        }
    }

    /**
     * Pause the step until its one-time callback URL is called or its time runs out.
     *
     * @param  array<string, mixed>  $config
     */
    private function pauseForWait(NodeRun $nodeRun, array $config): void
    {
        $timeout = $config['timeout_seconds'] ?? null;

        $nodeRun->transitionFrom([NodeRunStatus::Running], [
            'status' => NodeRunStatus::AwaitingCallback,
            'callback_token' => Str::random(64),
            'callback_expires_at' => is_numeric($timeout) ? now()->addSeconds((int) $timeout) : null,
        ]);
    }

    /**
     * Complete a running step and move the run on, after a delay when the step asked for one.
     *
     * @param  array<string, mixed>  $output
     */
    private function settle(Run $run, NodeRun $nodeRun, array $output, int $delaySeconds = 0): void
    {
        $usage = is_array($output['usage'] ?? null) ? $output['usage'] : null;

        if (! $nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Completed, 'output' => $output, 'usage' => $usage, 'finished_at' => now()])) {
            return;
        }

        $pending = DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id);

        if ($delaySeconds > 0) {
            $pending->delay(now()->addSeconds($delaySeconds));
        }
    }

    /**
     * Get the run's data for templates: its input, how it started, and every completed step's output, Input steps seeded from the input.
     *
     * An item of a step with loop mode on also sees what the step itself would: the outer run's input and steps.
     *
     * @param  Graph  $graph
     *
     * @return array{input: array<string, mixed>, nodes: array<string, mixed>, run: array{id: string, trigger_type: string}}
     */
    private function context(Run $run, ?NodeRun $nodeRun, array $graph): array
    {
        $outer = $this->outerContext($run);
        /** @var array<string, mixed> $outputs */
        $outputs = $run->nodeRuns()->where('status', NodeRunStatus::Completed)->when($nodeRun instanceof NodeRun, fn (Builder $query): Builder => $query->whereKeyNot($nodeRun?->id))->pluck('output', 'key')->all();

        return [
            'input' => [...$outer['input'], ...$run->input ?? []],
            'nodes' => [...$outer['nodes'], ...WorkflowIo::inputOutputs($graph, $run->input ?? []), ...$outputs],
            'run' => ['id' => $run->id, 'trigger_type' => $run->trigger_type],
        ];
    }

    /**
     * Get what the run around a looped step's item sees, or nothing for any other run.
     *
     * @return array{input: array<string, mixed>, nodes: array<string, mixed>}
     */
    private function outerContext(Run $run): array
    {
        $outer = $run->parent_run_id !== null && Workflow::query()->whereKey($run->workflow_id)->where('is_internal', true)->exists() ? Run::query()->find($run->parent_run_id) : null;

        return $outer instanceof Run ? array_intersect_key($this->context($outer, null, RunGraph::of($outer)), ['input' => true, 'nodes' => true]) : ['input' => [], 'nodes' => []];
    }
}
