<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use App\Ai\Agents\Workflows\WorkflowExplanationAgent;
use App\Ai\Agents\Workflows\WorkflowImprovementAgent;
use App\Ai\Agents\Workflows\WorkflowNodeConfigAgent;
use App\Ai\Agents\Workflows\WorkflowNodeSuggestionAgent;
use App\Ai\Tools\Workflows\InspectNodeSchemaTool;
use App\Data\Integrations\NodeDescriptor;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Workflows\Diagnostics\NodeOutputShapes;
use App\Services\Workflows\Validation\GraphValidator;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * One-shot helpers over a builder draft: suggest next steps, configure a step, explain the workflow, review it.
 *
 * None of them changes the draft: they return proposals the editor applies.
 * Whatever the model returns is kept only where it names real steps and
 * node types. Each is charged as a builder call.
 */
final readonly class BuilderAssistant
{
    private const array PRIORITIES = ['high', 'medium', 'low'];

    public function __construct(
        private NodeRegistry $nodes,
        private GraphValidator $validator,
        private NodeOutputShapes $outputShapes,
        private BuilderModels $models,
        private CreditGate $creditGate,
    ) {}

    /**
     * Suggest up to five node types to add next.
     *
     * @return list<array{type: string, name: string, reason: string, connect_from: ?string}>
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    public function suggestNodes(WorkflowBuilderSession $session, User $member, ?ModelCatalog $model, ?string $note): array
    {
        $result = $this->ask($session, $member, $model, new WorkflowNodeSuggestionAgent, implode("\n\n", array_filter([$this->draft($session), $this->catalog(), filled($note) ? "The user's note: {$note}" : null])));
        $keys = array_column($session->currentGraph()['nodes'], 'key');
        $suggestions = [];

        foreach (Cast::rows($result['suggestions'] ?? []) as $suggestion) {
            $type = Cast::string($suggestion['type'] ?? null);
            $node = $this->nodes->descriptor($type);

            if (! $node instanceof NodeDescriptor || isset($suggestions[$type])) {
                continue;
            }

            $from = $suggestion['connect_from'] ?? null;
            $suggestions[$type] = ['type' => $type, 'name' => $node->name, 'reason' => Cast::string($suggestion['reason'] ?? null), 'connect_from' => is_string($from) && in_array($from, $keys, true) ? $from : null];
        }

        return array_slice(array_values($suggestions), 0, 5);
    }

    /**
     * Propose a config for a new step of a type, or for an existing step.
     *
     * @return array{type: string, config: array<string, mixed>, explanation: string, needs_from_user: list<string>, errors: list<string>}
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    public function configureNode(WorkflowBuilderSession $session, User $member, string $instruction, ?string $type, ?string $key, ?ModelCatalog $model): array
    {
        $existing = null;

        if ($key !== null) {
            $existing = array_find($session->currentGraph()['nodes'], fn (array $node): bool => $node['key'] === $key) ?? throw new InvalidArgumentException("There is no node with key [{$key}] in the draft.");
        }

        $type ??= $existing['type'] ?? null;
        $node = $type === null ? null : $this->nodes->descriptor($type);

        if (! $node instanceof NodeDescriptor) {
            throw new InvalidArgumentException('There is no node for type ['.($type ?? '').'].');
        }

        $result = $this->ask($session, $member, $model, new WorkflowNodeConfigAgent, implode("\n\n", array_filter([
            "Node type: {$node->type} ({$node->name}): {$node->description}",
            InspectNodeSchemaTool::WIRING[$node->type] ?? null,
            'Config schema: '.json_encode($node->configSchema, JSON_THROW_ON_ERROR),
            $existing !== null ? "This is the existing node [{$key}]; its current config is: ".json_encode($existing['config'], JSON_THROW_ON_ERROR) : null,
            $this->draft($session),
            $this->knownOutputs($session),
            "What the user wants this node to do: {$instruction}",
        ])));

        $decoded = json_decode(Cast::string($result['config_json'] ?? null), true);
        /** @var array<string, mixed> $config */
        $config = is_array($decoded) && ! array_is_list($decoded) ? $decoded : [];

        return [
            'type' => $node->type,
            'config' => $config,
            'explanation' => Cast::string($result['explanation'] ?? null),
            'needs_from_user' => Cast::strings($result['needs_from_user'] ?? []),
            'errors' => GraphValidator::texts($this->validator->configIssues([['key' => $key ?? $node->type, 'type' => $node->type, 'config' => $config]], requireFields: true)),
        ];
    }

    /**
     * Explain the workflow in plain language, step by step.
     *
     * @return array{summary: string, steps: list<array{key: string, description: string}>}
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    public function explain(WorkflowBuilderSession $session, User $member, ?ModelCatalog $model): array
    {
        $result = $this->ask($session, $member, $model, new WorkflowExplanationAgent, $this->draft($session));
        $keys = array_column($session->currentGraph()['nodes'], 'key');

        return [
            'summary' => Cast::string($result['summary'] ?? null),
            'steps' => array_values(array_map(
                fn (array $step): array => ['key' => Cast::string($step['key']), 'description' => Cast::string($step['description'] ?? null)],
                array_filter(Cast::rows($result['steps'] ?? []), fn (array $step): bool => in_array($step['key'] ?? null, $keys, true)),
            )),
        ];
    }

    /**
     * Suggest up to seven improvements, using the validator's findings.
     *
     * @return list<array{title: string, description: string, priority: string, node_keys: list<string>, suggested_type: ?string}>
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    public function suggestImprovements(WorkflowBuilderSession $session, User $member, ?ModelCatalog $model): array
    {
        $graph = $session->currentGraph();
        $issues = GraphValidator::texts($this->validator->issues($graph['nodes'], $graph['edges'], $session->workspace_id, $session->workflow_id));
        $result = $this->ask($session, $member, $model, new WorkflowImprovementAgent, implode("\n\n", [
            $this->draft($session),
            'Validator findings: '.($issues === [] ? 'none' : json_encode($issues, JSON_THROW_ON_ERROR)),
            $this->catalog(),
        ]));
        $keys = array_column($graph['nodes'], 'key');
        $improvements = [];

        foreach (Cast::rows($result['improvements'] ?? []) as $improvement) {
            $title = Cast::string($improvement['title'] ?? null);

            if ($title === '') {
                continue;
            }

            $priority = Cast::string($improvement['priority'] ?? null);
            $suggested = Cast::string($improvement['suggested_type'] ?? null);
            $improvements[] = [
                'title' => $title,
                'description' => Cast::string($improvement['description'] ?? null),
                'priority' => in_array($priority, self::PRIORITIES, true) ? $priority : 'medium',
                'node_keys' => array_values(array_intersect(Cast::strings($improvement['node_keys'] ?? []), $keys)),
                'suggested_type' => $this->nodes->has($suggested) ? $suggested : null,
            ];
        }

        return array_slice($improvements, 0, 7);
    }

    /**
     * Prompt an assist agent on the builder's models and charge it.
     *
     * @param  Agent&HasStructuredOutput  $agent
     *
     * @return array<mixed>
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    private function ask(WorkflowBuilderSession $session, User $member, ?ModelCatalog $model, Agent $agent, string $prompt): array
    {
        $this->creditGate->assertCanSpend($session->workspace);

        [$response] = $this->models->call($session, $member->id, $model, $session, 'Workflow builder assist', fn (array $providers): AgentResponse => $agent->prompt($prompt, provider: $providers));

        return $response instanceof StructuredAgentResponse ? $response->toArray() : [];
    }

    /** Describe the draft for a prompt. */
    private function draft(WorkflowBuilderSession $session): string
    {
        $graph = $session->currentGraph();

        if ($graph['nodes'] === []) {
            return "The workflow \"{$session->title}\" has no nodes yet.";
        }

        return "The workflow \"{$session->title}\":\n".json_encode([
            'nodes' => array_map(fn (array $node): array => ['key' => $node['key'], 'type' => $node['type'], 'config' => $node['config']], $graph['nodes']),
            'edges' => $graph['edges'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** List the node types for a prompt. */
    private function catalog(): string
    {
        return "Node types you can use:\n".implode("\n", array_map(fn (NodeDescriptor $node): string => "- {$node->type} ({$node->category}): {$node->name}; {$node->description}", array_filter($this->nodes->descriptors(), fn (NodeDescriptor $node): bool => $node->listed)));
    }

    /** List the known output fields of the draft's steps, or null when none is known. */
    private function knownOutputs(WorkflowBuilderSession $session): ?string
    {
        $lines = [];

        foreach ($session->currentGraph()['nodes'] as $node) {
            $schema = $this->outputShapes->schemaFor($session->workspace, $node['type']);

            if ($schema !== null) {
                $lines[] = "- nodes.{$node['key']}: ".implode(', ', array_keys($schema));
            }
        }

        return $lines === [] ? null : "Known output fields of the draft's nodes:\n".implode("\n", $lines);
    }
}
