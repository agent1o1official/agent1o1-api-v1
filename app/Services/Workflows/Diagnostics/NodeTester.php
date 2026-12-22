<?php

declare(strict_types=1);

namespace App\Services\Workflows\Diagnostics;

use App\Contracts\Integrations\HandledByEngine;
use App\Contracts\Integrations\SendsToModel;
use App\Data\Integrations\NodeContext;
use App\Data\Workflows\ValidationIssue;
use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Workflows\InvalidNodeInput;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Services\Ai\Calls\ProviderErrorMessage;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Integrations\Secrets\PlatformSecrets;
use App\Services\Integrations\Secrets\SecretDestinations;
use App\Services\Integrations\Secrets\SecretRedactor;
use App\Services\Integrations\Secrets\SecretResolver;
use App\Services\Integrations\Templates\TemplateResolver;
use App\Services\Workflows\Templates\EditorMetadata;
use App\Services\Workflows\Templates\ResolvedConfigCaster;
use App\Services\Workflows\Validation\ConfigSchemaValidator;
use App\Services\Workflows\WorkflowIo;
use Throwable;

/**
 * Run one draft step for real, from the editor's "test this step", without publishing or running the rest.
 *
 * It calls the node, so a Slack step posts a real message, and it is
 * recorded as a run of its own and charged like any step. A step that fails
 * is a successful test: the failure is returned, not thrown.
 */
final readonly class NodeTester
{
    public const string TRIGGER_TYPE = 'node_test';

    public function __construct(
        private NodeRegistry $nodes,
        private ConfigSchemaValidator $configValidator,
        private TemplateResolver $templates,
        private ResolvedConfigCaster $caster,
        private SecretResolver $secrets,
        private SecretRedactor $redactor,
        private PlatformSecrets $platformSecrets,
        private CreditGate $creditGate,
        private SecretDestinations $destinations,
    ) {}

    /**
     * Test the step with stand-ins for the run input and earlier steps' outputs, using unsaved settings when given.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $upstream  earlier steps' outputs by key
     * @param  ?array<string, mixed>  $configOverride
     *
     * @throws WorkflowInvalid when the step can't be tested on its own or its settings are wrong
     * @throws InsufficientCredits
     */
    public function test(Workflow $workflow, WorkflowNode $node, array $input = [], array $upstream = [], ?User $user = null, ?array $configOverride = null): NodeRun
    {
        $config = EditorMetadata::strip($configOverride ?? $node->config ?? []);

        if (! $this->nodes->has($node->type) || $this->nodes->resolve($node->type) instanceof HandledByEngine) {
            throw new WorkflowInvalid([new ValidationIssue("Step '{$node->key}' can't be tested on its own: '{$node->type}' only runs inside a full run, or no longer exists.", $node->key)]);
        }

        $contract = $this->nodes->resolve($node->type);
        $issues = array_map(fn (array $issue): ValidationIssue => ValidationIssue::forNodeConfig($node->key, $issue), $this->configValidator->issues($contract->configSchema(), $config));

        if ($issues !== []) {
            throw new WorkflowInvalid($issues);
        }

        $this->creditGate->assertCanSpend($workflow->workspace);

        $run = Run::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'runnable_type' => Run::WORKFLOW_RUNNABLE,
            'runnable_id' => $workflow->id,
            'workflow_id' => $workflow->id,
            'trigger_type' => self::TRIGGER_TYPE,
            'input' => $input,
            'triggered_by' => $user?->id,
        ])->markRunning();

        $nodeRun = $run->nodeRuns()->create(['key' => $node->key, 'type' => $node->type, 'input' => $input, 'status' => NodeRunStatus::Running, 'started_at' => now()]);
        $context = ['input' => $input, 'nodes' => [...WorkflowIo::inputOutputs($workflow->draftGraph(), $input), ...$upstream], 'run' => ['id' => $run->id, 'trigger_type' => self::TRIGGER_TYPE]];
        $secrets = $this->secrets->forConfig($workflow->workspace_id, $config);

        try {
            $secrets->assertComplete();

            if ($contract instanceof SendsToModel && $secrets->sensitiveKeys !== []) {
                throw new InvalidNodeInput([SendsToModel::REFUSAL]);
            }

            $exposed = $this->destinations->exposed($contract, $config, $secrets);

            if ($exposed !== []) {
                throw new InvalidNodeInput([SecretDestinations::refusal($exposed)]);
            }

            $resolved = $this->templates->resolve($config, [...$context, ...$secrets->context()]);
            $output = $contract->execute(new NodeContext($workflow->workspace_id, $user?->id, $run->id, $context), $this->caster->cast($contract->configSchema(), $config, Cast::array($resolved)));
            $output = $this->redactor->redact($output, $secrets->sensitiveValues());
            $output = is_array($output) ? $output : [];

            $nodeRun->update(['status' => NodeRunStatus::Completed, 'output' => $output, 'usage' => is_array($output['usage'] ?? null) ? $output['usage'] : null, 'finished_at' => now()]);
            $run->markCompleted([$node->key => $output]);
        } catch (Throwable $e) {
            $message = $this->platformSecrets->redact(ProviderErrorMessage::for($e), $secrets->sensitiveValues());

            $nodeRun->update(['status' => NodeRunStatus::Failed, 'error' => $message, 'finished_at' => now()]);
            $run->markFailed($message);
        }

        return $nodeRun->refresh();
    }
}
