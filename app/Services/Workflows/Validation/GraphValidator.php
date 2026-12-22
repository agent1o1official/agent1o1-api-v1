<?php

declare(strict_types=1);

namespace App\Services\Workflows\Validation;

use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SendsToModel;
use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Workflows\ValidationIssue;
use App\Enums\Workflows\TriggerNodeType;
use App\Models\Ai\ModelCatalog;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Rules\SafeOutboundUrl;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Approvals\ApprovalForm;
use App\Services\Auth\Timezones;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\ConditionEvaluator;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Integrations\Secrets\SecretDestinations;
use App\Services\Integrations\Secrets\SecretResolver;
use App\Services\Workflows\LoopModeCompiler;
use App\Services\Workflows\Templates\EditorMetadata;
use App\Services\Workflows\WorkflowIo;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Find what is wrong with a workflow graph: what makes it impossible to store, and what keeps it from publishing.
 *
 * @phpstan-import-type GraphNode from Workflow
 * @phpstan-import-type GraphEdge from Workflow
 */
final readonly class GraphValidator
{
    public function __construct(
        private NodeRegistry $nodes,
        private ConfigSchemaValidator $configValidator,
        private SecretResolver $secrets,
        private SecretDestinations $destinations,
        private WorkspaceModels $workspaceModels,
    ) {}

    /**
     * Get everything that keeps a graph from publishing, later checks skipped once an earlier one fails.
     *
     * Given a workspace, secrets and AI models are checked against what it has and may use; given the workflow, that it never ends up running itself.
     *
     * @param  list<GraphNode>  $nodes
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    public function issues(array $nodes, array $edges, ?string $workspaceId = null, ?string $workflowId = null): array
    {
        if ($nodes === []) {
            return [new ValidationIssue('Add at least one step before publishing.', detail: 'The graph has no nodes.')];
        }

        $structural = $this->structuralIssues($nodes, $edges);

        if ($structural !== []) {
            return $structural;
        }

        $keys = array_column($nodes, 'key');
        $cycle = $this->cycleIssues($keys, self::healthyAdjacency($edges));

        if ($cycle !== []) {
            return $cycle;
        }

        if (self::entryKeys($keys, $edges) === []) {
            return [new ValidationIssue('Every step has a connection coming into it, so the workflow has nowhere to start.', detail: 'The graph has no entry node; every node has an incoming edge.')];
        }

        $unreachable = $this->unreachableIssues($keys, $edges);

        if ($unreachable !== []) {
            return $unreachable;
        }

        return [
            ...$this->unknownTypeIssues($nodes),
            ...$this->configIssues($nodes, requireFields: true),
            ...$this->stepOptionIssues($nodes),
            ...$this->triggerConfigIssues($nodes, $workflowId),
            ...$this->branchIssues($nodes, $edges),
            ...($workflowId === null ? [] : $this->selfCallIssues($nodes, $workflowId)),
            ...WorkflowIo::issues($nodes),
            ...resolve(LoopModeCompiler::class)->issues($nodes),
            ...$this->approvalFormIssues($nodes),
            ...($workspaceId === null ? [] : $this->unknownSecretIssues($nodes, $workspaceId)),
            ...($workspaceId === null ? [] : $this->secretToModelIssues($nodes, $workspaceId)),
            ...($workspaceId === null ? [] : $this->secretDestinationIssues($nodes, $workspaceId)),
            ...($workspaceId === null ? [] : $this->unavailableModelIssues($nodes, $workspaceId)),
        ];
    }

    /**
     * Get what makes a graph impossible to store, which every save checks: a repeated step key, or a connection to a step that isn't there.
     *
     * @param  list<array{key: string, type: string, config: array<string, mixed>}>  $nodes
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    public function structuralIssues(array $nodes, array $edges): array
    {
        $seen = [];
        $issues = [];

        foreach ($nodes as $node) {
            if (isset($seen[$node['key']])) {
                $issues[] = new ValidationIssue("Two steps share the key '{$node['key']}'.", $node['key'], detail: "Duplicate node key '{$node['key']}'.");
            }

            $seen[$node['key']] = true;
        }

        if ($issues !== []) {
            return $issues;
        }

        $triggers = [];

        foreach ($nodes as $node) {
            if ($this->isTriggerEntry($node)) {
                $triggers[$node['key']] = true;
            }
        }

        foreach ($edges as $edge) {
            if (isset($triggers[$edge['to']])) {
                $issues[] = new ValidationIssue('A trigger must be the first step: remove the connection leading into it.', $edge['to'], detail: "Trigger node '{$edge['to']}' has an incoming edge.");
            }

            if (! isset($seen[$edge['from']])) {
                $issues[] = new ValidationIssue('A connection starts from a step that no longer exists.', detail: "Edge references unknown source node '{$edge['from']}'.");
            }

            if (! isset($seen[$edge['to']])) {
                $issues[] = new ValidationIssue('A connection points to a step that no longer exists.', detail: "Edge references unknown target node '{$edge['to']}'.");
            }
        }

        return $issues;
    }

    /**
     * Get the settings problems of steps whose node has a schema.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    public function configIssues(array $nodes, bool $requireFields): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $schema = $this->nodes->descriptor($node['type'])?->configSchema;

            if ($schema === null) {
                continue;
            }

            foreach ($this->configValidator->issues($schema, $node['config'], requireFields: $requireFields) as $issue) {
                $issues[] = ValidationIssue::forNodeConfig($node['key'], $issue);
            }
        }

        return $issues;
    }

    /**
     * Get the run settings a step asks for that nothing honours: a running step can't be interrupted, so a per-step timeout would be a promise not kept.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function stepOptionIssues(array $nodes): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if ((Cast::array($node['config']['_options'] ?? [])['timeout_seconds'] ?? null) !== null) {
                $issues[] = new ValidationIssue("Per-step timeouts aren't supported: a running step can't be interrupted.", $node['key'], detail: "Node '{$node['key']}': _options.timeout_seconds is not supported; a running node cannot be interrupted.");
            }
        }

        return $issues;
    }

    /**
     * Determine whether a step starts runs: a trigger step, or an app reader switched on as one.
     *
     * @param  array{type: string, config: array<string, mixed>}  $node
     */
    public function isTriggerEntry(array $node): bool
    {
        if (TriggerNodeType::isTriggerNode($node['type'])) {
            return true;
        }

        return ($node['config']['activate'] ?? false) === true && $this->nodes->has($node['type']) && $this->nodes->resolve($node['type']) instanceof SupportsTriggerMode;
    }

    /**
     * Get the steps a run starts at: those no success path leads into, leaving out steps that only handle another's failure; a step a failure connection leads back to from further down still starts the run, as nothing else would.
     *
     * @param  list<string>  $keys
     * @param  list<GraphEdge>  $edges
     *
     * @return list<string>
     */
    public static function entryKeys(array $keys, array $edges): array
    {
        $hasIncoming = [];
        $handles = [];

        foreach ($edges as $edge) {
            if ($edge['condition'] === WorkflowEdge::ERROR_CONDITION) {
                $handles[$edge['to']][] = $edge['from'];
            } else {
                $hasIncoming[$edge['to']] = true;
            }
        }

        $healthy = self::healthyAdjacency($edges);

        return array_values(array_filter($keys, fn (string $key): bool => ! isset($hasIncoming[$key]) && array_diff($handles[$key] ?? [], self::reachableFrom($key, $healthy)) === []));
    }

    /**
     * Map each step to the steps it leads to when it succeeds, leaving out failure connections.
     *
     * @param  list<GraphEdge>  $edges
     *
     * @return array<string, list<string>>
     */
    public static function healthyAdjacency(array $edges): array
    {
        return self::adjacency(array_values(array_filter($edges, fn (array $edge): bool => $edge['condition'] !== WorkflowEdge::ERROR_CONDITION)));
    }

    /**
     * Get the steps a step leads to, itself included.
     *
     * @param  array<string, list<string>>  $adjacency
     *
     * @return list<string>
     */
    private static function reachableFrom(string $key, array $adjacency): array
    {
        $reachable = [$key => true];
        $queue = [$key];

        while ($queue !== []) {
            foreach ($adjacency[array_shift($queue)] ?? [] as $next) {
                if (! isset($reachable[$next])) {
                    $reachable[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return array_map(strval(...), array_keys($reachable));
    }

    /**
     * Map each step to the steps it can lead to, whether it succeeds or fails.
     *
     * @param  list<GraphEdge>  $edges
     *
     * @return array<string, list<string>>
     */
    public static function adjacency(array $edges): array
    {
        $adjacency = [];

        foreach ($edges as $edge) {
            $adjacency[$edge['from']][] = $edge['to'];
        }

        return $adjacency;
    }

    /**
     * Drop exact repeats of a connection, which change nothing and sit invisibly on top of their twin.
     *
     * @param  list<GraphEdge>  $edges
     *
     * @return list<GraphEdge>
     */
    public static function uniqueEdges(array $edges): array
    {
        $unique = [];

        foreach ($edges as $edge) {
            $unique[json_encode([$edge['from'], $edge['to'], $edge['condition']], JSON_THROW_ON_ERROR)] = $edge;
        }

        return array_values($unique);
    }

    /**
     * Get the plain texts of issues.
     *
     * @param  list<ValidationIssue>  $issues
     *
     * @return list<string>
     */
    public static function texts(array $issues): array
    {
        return array_map(fn (ValidationIssue $issue): string => $issue->text(), $issues);
    }

    /**
     * Find a connection that loops back.
     *
     * @param  list<string>  $keys
     * @param  array<string, list<string>>  $adjacency
     *
     * @return list<ValidationIssue>
     */
    private function cycleIssues(array $keys, array $adjacency): array
    {
        $state = array_fill_keys($keys, 0);

        foreach ($keys as $key) {
            if ($state[$key] === 0 && $this->hasCycleFrom($key, $adjacency, $state)) {
                return [new ValidationIssue('The workflow loops back on itself. Remove the connection that closes the loop, or use a Loop step.', detail: 'The graph contains a cycle.')];
            }
        }

        return [];
    }

    /**
     * Walk from a step, finding a step already on the path.
     *
     * @param  array<string, list<string>>  $adjacency
     * @param  array<string, int>  $state  0 unvisited, 1 on the path, 2 done
     */
    private function hasCycleFrom(string $key, array $adjacency, array &$state): bool
    {
        $state[$key] = 1;

        foreach ($adjacency[$key] ?? [] as $next) {
            if (($state[$next] ?? 2) === 1 || (($state[$next] ?? 2) === 0 && $this->hasCycleFrom($next, $adjacency, $state))) {
                return true;
            }
        }

        $state[$key] = 2;

        return false;
    }

    /**
     * Find steps no start step leads to.
     *
     * @param  list<string>  $keys
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    private function unreachableIssues(array $keys, array $edges): array
    {
        $adjacency = self::adjacency($edges);
        $queue = self::entryKeys($keys, $edges);
        $visited = array_fill_keys($queue, true);

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($adjacency[$current] ?? [] as $next) {
                if (! isset($visited[$next])) {
                    $visited[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        $issues = [];

        foreach ($keys as $key) {
            if (! isset($visited[$key])) {
                $issues[] = new ValidationIssue("This step isn't connected to the start of the workflow, so it would never run.", $key, detail: "Node '{$key}' is unreachable from any entry node.");
            }
        }

        return $issues;
    }

    /**
     * Find connections named after a branch their Router, Switch or Filter never takes, which would leave what follows never running.
     *
     * @param  list<GraphNode>  $nodes
     * @param  list<GraphEdge>  $edges
     *
     * @return list<ValidationIssue>
     */
    private function branchIssues(array $nodes, array $edges): array
    {
        $branches = [];

        foreach ($nodes as $node) {
            $branches[$node['key']] = $this->branchesOf($node);
        }

        $issues = [];

        foreach ($edges as $edge) {
            $known = $branches[$edge['from']] ?? null;

            if ($known !== null && $edge['condition'] !== null && $edge['condition'] !== WorkflowEdge::ERROR_CONDITION && ! in_array($edge['condition'], $known, true)) {
                $issues[] = new ValidationIssue("The connection to \"{$edge['to']}\" follows a branch named \"{$edge['condition']}\", which this step doesn't have. Its branches are: ".implode(', ', $known).'.', $edge['from'], detail: "Node '{$edge['from']}': no branch named '{$edge['condition']}' for the edge to '{$edge['to']}'.");
            }
        }

        return $issues;
    }

    /**
     * Get the branches a step can send a run down, or null when they aren't known before it runs.
     *
     * @param  GraphNode  $node
     *
     * @return ?list<string>
     */
    private function branchesOf(array $node): ?array
    {
        $config = $node['config'];

        if (isset($config['_loop'])) {
            return null;
        }

        $names = match ($node['type']) {
            'filter' => ['passed', 'failed'],
            'router' => [...array_map(fn (array $route): string => Cast::string($route['result'] ?? ''), Cast::rows($config['conditions'] ?? [])), 'default'],
            'switch' => is_array($config['cases'] ?? null) ? [...array_map(fn (mixed $branch): string => trim(Cast::string($branch)), array_values($config['cases'])), trim(Cast::string($config['default_branch'] ?? '')) ?: 'default'] : null,
            default => null,
        };

        return $names === null || array_any($names, fn (string $name): bool => str_contains($name, '{{')) ? null : array_values(array_unique($names));
    }

    /**
     * Find Sub-workflow and Loop steps that lead back to this workflow, by way of what is published now.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function selfCallIssues(array $nodes, string $workflowId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $queue = $this->calledBy([$node]);
            $seen = [];

            while ($queue !== []) {
                $called = array_shift($queue);

                if ($called === $workflowId) {
                    $issues[] = new ValidationIssue('This step would run this same workflow again, without end. Pick another workflow.', $node['key'], 'workflow_id', "Node '{$node['key']}': its workflow leads back to this one.");

                    break;
                }

                if (! isset($seen[$called])) {
                    $seen[$called] = true;
                    array_push($queue, ...$this->calledBy(Cast::rows(Workflow::query()->with('currentVersion')->find($called)->currentVersion->graph['nodes'] ?? [])));
                }
            }
        }

        return $issues;
    }

    /**
     * Get the workflows that steps run.
     *
     * @param  list<array<string, mixed>>  $nodes
     *
     * @return list<string>
     */
    private function calledBy(array $nodes): array
    {
        $ids = array_map(fn (array $node): string => in_array($node['type'] ?? null, ['subflow', 'loop'], true) ? Cast::string(Cast::array($node['config'] ?? [])['workflow_id'] ?? '') : '', $nodes);

        return array_values(array_filter($ids, Str::isUuid(...)));
    }

    /**
     * Find steps whose type no longer exists.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function unknownTypeIssues(array $nodes): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if (! $this->nodes->has($node['type'])) {
                $issues[] = new ValidationIssue("This step's type no longer exists. Replace or remove it.", $node['key'], detail: "Node '{$node['key']}': there is no node type [{$node['type']}].");
            }
        }

        return $issues;
    }

    /**
     * Check each Human Approval step's questions.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function approvalFormIssues(array $nodes): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if ($node['type'] === 'human_approval') {
                foreach (ApprovalForm::problems($node['config']) as $problem) {
                    $issues[] = new ValidationIssue($problem, $node['key'], 'fields', "Node '{$node['key']}': {$problem}");
                }
            }
        }

        return $issues;
    }

    /**
     * Check what a trigger step's schema can't: publishing turns it into a trigger the scheduler and poller use.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function triggerConfigIssues(array $nodes, ?string $workflowId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $config = $node['config'];
            $key = $node['key'];
            $filled = fn (string $field): bool => ! in_array($config[$field] ?? null, [null, '', []], true);

            if ($filled('batch_seconds') && $filled('debounce_seconds')) {
                $issues[] = new ValidationIssue('Use either "Group events" or "Wait for quiet", not both.', $key, 'debounce_seconds');
            }

            $type = TriggerNodeType::tryFrom($node['type']);

            if ($type === TriggerNodeType::Schedule) {
                array_push($issues, ...$this->scheduleIssues($key, $config, $workflowId));
            }

            if (in_array($type, [TriggerNodeType::Webhook, TriggerNodeType::Polling], true)) {
                array_push($issues, ...$this->triggerFilterIssues($key, $config['filters'] ?? null));
            }

            if ($type === TriggerNodeType::Webhook) {
                $headerName = Cast::string($config['header_name'] ?? '');

                if ($headerName !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/', $headerName) !== 1) {
                    $issues[] = new ValidationIssue('A header name can only use letters, numbers and dashes.', $key, 'header_name');
                }

                foreach (Cast::strings($config['pass_headers'] ?? []) as $name) {
                    if (preg_match('/^[A-Za-z0-9-]{1,64}$/', trim($name)) !== 1) {
                        $issues[] = new ValidationIssue('A header name can only use letters, numbers and dashes.', $key, 'pass_headers');

                        break;
                    }
                }
            }

            if ($type === TriggerNodeType::Polling && $filled('url') && Validator::make(['url' => $config['url']], ['url' => [new SafeOutboundUrl]])->fails()) {
                $issues[] = new ValidationIssue('The polling URL must be a public http(s) address.', $key, 'url');
            }
        }

        return $issues;
    }

    /**
     * Check a schedule: a valid cron or a future one-time run, not both, in a known timezone.
     *
     * @param  array<string, mixed>  $config
     *
     * @return list<ValidationIssue>
     */
    private function scheduleIssues(string $key, array $config, ?string $workflowId): array
    {
        $issues = [];
        $cron = Cast::string($config['cron'] ?? '');
        $once = Cast::string($config['run_once_at'] ?? '');

        if ($cron !== '' && ! CronExpression::isValidExpression($cron)) {
            $issues[] = new ValidationIssue('This schedule is not a valid cron expression.', $key, 'cron');
        }

        if ($cron === '' && $once === '') {
            $issues[] = new ValidationIssue('Set a repeating schedule or a one-time run.', $key, 'cron');
        }

        if ($cron !== '' && $once !== '') {
            $issues[] = new ValidationIssue('Use either a repeating schedule or a one-time run, not both.', $key, 'run_once_at');
        }

        if ($once !== '' && ! Trigger::nextRunFor($config, now(), true) instanceof CarbonImmutable && ! $this->alreadyScheduled($workflowId, $key, $once)) {
            $issues[] = new ValidationIssue('The one-time run must be a valid date and time in the future.', $key, 'run_once_at');
        }

        if (Cast::string($config['timezone'] ?? '') !== '' && Timezones::canonical($config['timezone']) === null) {
            $issues[] = new ValidationIssue('Pick a timezone from the list.', $key, 'timezone');
        }

        return $issues;
    }

    /** Determine whether this one-time run is the one already published, so having run doesn't block other edits. */
    private function alreadyScheduled(?string $workflowId, string $key, string $once): bool
    {
        if ($workflowId === null) {
            return false;
        }

        $trigger = Trigger::query()->where('target_type', 'workflow')->where('target_id', $workflowId)->where('trigger_node_key', $key)->first();

        return ($trigger->config['run_once_at'] ?? null) === $once;
    }

    /**
     * Check a trigger's "Only run when" conditions, so a mistake shows in the editor rather than as events that never run.
     *
     * @return list<ValidationIssue>
     */
    private function triggerFilterIssues(string $key, mixed $filters): array
    {
        if ($filters === null || $filters === []) {
            return [];
        }

        if (! is_array($filters) || ! array_is_list($filters)) {
            return [new ValidationIssue('"Only run when" must be a list of conditions.', $key, 'filters')];
        }

        foreach ($filters as $filter) {
            if (! is_array($filter) || Cast::string($filter['path'] ?? '') === '') {
                return [new ValidationIssue('Each "Only run when" condition needs a path.', $key, 'filters')];
            }

            $operator = Cast::string($filter['operator'] ?? 'equals');

            if (! ConditionEvaluator::isKnown($operator)) {
                return [new ValidationIssue("\"{$operator}\" is not a condition this trigger understands.", $key, 'filters')];
            }

            if ($operator === 'matches_regex' && ! ConditionEvaluator::isValidPattern($filter['value'] ?? null)) {
                return [new ValidationIssue('A "Matches pattern" condition needs a valid pattern of at most 200 characters.', $key, 'filters')];
            }

            if (! in_array($filter['source'] ?? 'payload', ['payload', 'header'], true)) {
                return [new ValidationIssue('A condition checks either the "payload" or a "header".', $key, 'filters')];
            }
        }

        return [];
    }

    /**
     * Find {{ secrets.X }} references the workspace has no secret for, which would fail the step at run time.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function unknownSecretIssues(array $nodes, string $workspaceId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            foreach ($this->secrets->missingByField($workspaceId, EditorMetadata::strip($node['config'])) as $field => $keys) {
                $names = implode(', ', $keys);
                $issues[] = new ValidationIssue(count($keys) === 1 ? "No secret named {$names}. Add it or pick another." : "No secrets named {$names}. Add them or pick others.", $node['key'], $field, "Node '{$node['key']}': config.{$field} references unknown secret(s) {$names}.");
            }
        }

        return $issues;
    }

    /**
     * Find AI and Agent steps whose settings would send a secret to a model.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function secretToModelIssues(array $nodes, string $workspaceId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            if (! $this->nodes->has($node['type']) || ! $this->nodes->resolve($node['type']) instanceof SendsToModel) {
                continue;
            }

            foreach (EditorMetadata::strip($node['config']) as $field => $value) {
                if ($this->secrets->usesSecret($workspaceId, [$field => $value])) {
                    $issues[] = new ValidationIssue(SendsToModel::REFUSAL, $node['key'], $field, "Node '{$node['key']}': config.{$field} would send a secret to a model.");
                }
            }
        }

        return $issues;
    }

    /**
     * Find steps that would let run data choose where a secret goes.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function secretDestinationIssues(array $nodes, string $workspaceId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $contract = $this->nodes->has($node['type']) ? $this->nodes->resolve($node['type']) : null;

            if (! $contract instanceof Node || $contract instanceof SendsToModel) {
                continue;
            }

            $config = EditorMetadata::strip($node['config']);

            foreach ($this->destinations->exposed($contract, $config, $this->secrets->forConfig($workspaceId, $config, markUsed: false)) as $field) {
                $issues[] = new ValidationIssue(SecretDestinations::refusal([$field]), $node['key'], $field, "Node '{$node['key']}': config.{$field} would let run data choose where a secret goes.");
            }
        }

        return $issues;
    }

    /**
     * Find AI steps naming a model the workspace's members couldn't pick, since the API and the builder can name any.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    private function unavailableModelIssues(array $nodes, string $workspaceId): array
    {
        $issues = [];

        foreach ($nodes as $node) {
            $slug = Cast::string($node['config']['model_catalog_slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            $model = ModelCatalog::query()->where('slug', $slug)->first();

            $message = match (true) {
                $model === null => "There is no model named {$slug}. Pick another model.",
                $model->is_internal || ! $model->is_active && ! $model->hasHandedOver() => "This model isn't available. Pick another model.",
                ! $this->workspaceModels->allows($workspaceId, $model->id) => "This model isn't allowed in this workspace. Ask an admin, or pick another model.",
                default => null,
            };

            if ($message !== null) {
                $issues[] = new ValidationIssue($message, $node['key'], 'model_catalog_slug', "Node '{$node['key']}': config.model_catalog_slug [{$slug}] is not a model this workspace may use.");
            }
        }

        return $issues;
    }
}
