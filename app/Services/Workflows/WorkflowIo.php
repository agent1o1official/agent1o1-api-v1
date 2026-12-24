<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Data\Workflows\ValidationIssue;
use App\Enums\Integrations\InterfaceFieldType;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\InputsOutputs\WorkflowInputNode;
use App\Services\Integrations\Nodes\InputsOutputs\WorkflowOutputNode;

/**
 * What a graph's Input and Output steps mean for the workflow: the fields a run asks for, what each Input hands on, and a finished run's result.
 *
 * An Input's value comes straight from the run input, so the engine and the
 * dry run seed every Input step's output up front.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 *
 * @phpstan-type FormField array{key: string, label: string, type: string, required: bool, help: ?string, default: mixed, options: list<array{value: string, label: string}>}
 */
final class WorkflowIo
{
    public const string NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * Get the run form the Input steps describe, in canvas order.
     *
     * @param  Graph  $graph
     *
     * @return list<FormField>
     */
    public static function fields(array $graph): array
    {
        $fields = [];

        foreach (self::ordered(self::nodesOfType($graph, WorkflowInputNode::TYPE)) as $node) {
            $config = $node['config'];
            $name = trim(Cast::string($config['name'] ?? ''));

            if ($name === '' || isset($fields[$name])) {
                continue;
            }

            $type = WorkflowInputNode::typeOf($config);
            $label = Cast::string($config['label'] ?? '');
            $help = Cast::string($config['description'] ?? '');

            $fields[$name] = [
                'key' => $name,
                'label' => $label !== '' ? $label : $name,
                'type' => $type->value,
                'required' => (bool) ($config['required'] ?? false),
                'help' => $help !== '' ? $help : null,
                'default' => $type->coerce($config['default'] ?? null),
                'options' => $type === InterfaceFieldType::Select ? array_map(fn (string $option): array => ['value' => $option, 'label' => $option], Cast::strings($config['options'] ?? [])) : [],
            ];
        }

        return array_values($fields);
    }

    /**
     * Get the names a run's result can carry, once each, in canvas order.
     *
     * @param  Graph  $graph
     *
     * @return list<string>
     */
    public static function outputNames(array $graph): array
    {
        $names = [];

        foreach (self::ordered(self::nodesOfType($graph, WorkflowOutputNode::TYPE)) as $node) {
            $name = trim(Cast::string($node['config']['name'] ?? ''));

            if ($name !== '') {
                $names[$name] = true;
            }
        }

        return array_keys($names);
    }

    /**
     * Get every Input step's output for a run input, by step key.
     *
     * @param  Graph  $graph
     * @param  array<string, mixed>  $input
     *
     * @return array<string, array{value: mixed}>
     */
    public static function inputOutputs(array $graph, array $input): array
    {
        $outputs = [];

        foreach (self::nodesOfType($graph, WorkflowInputNode::TYPE) as $node) {
            $outputs[$node['key']] = ['value' => WorkflowInputNode::valueFor($node['config'], $input)];
        }

        return $outputs;
    }

    /**
     * Get a finished run's result: each completed Output step's value by name, or null when the graph has no Output steps.
     *
     * @param  Graph  $graph
     * @param  array<string, mixed>  $completedOutputs  by step key
     *
     * @return ?array<string, mixed>
     */
    public static function runResult(array $graph, array $completedOutputs): ?array
    {
        $outputs = self::nodesOfType($graph, WorkflowOutputNode::TYPE);

        if ($outputs === []) {
            return null;
        }

        $result = [];

        foreach ($outputs as $node) {
            $name = trim(Cast::string($node['config']['name'] ?? ''));

            if ($name !== '' && array_key_exists($node['key'], $completedOutputs)) {
                $result[$name] = data_get($completedOutputs[$node['key']], 'value');
            }
        }

        return $result;
    }

    /**
     * Find authoring problems with Input and Output steps: a name a run input can't carry, a repeated input, an empty dropdown, an output with nothing to return.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<ValidationIssue>
     */
    public static function issues(array $nodes): array
    {
        $issues = [];
        $inputNames = [];

        foreach ($nodes as $node) {
            $isInput = $node['type'] === WorkflowInputNode::TYPE;
            $isOutput = $node['type'] === WorkflowOutputNode::TYPE;

            if (! $isInput && ! $isOutput) {
                continue;
            }

            $config = $node['config'];
            $key = $node['key'];
            $name = trim(Cast::string($config['name'] ?? ''));

            if ($name !== '' && preg_match(self::NAME_PATTERN, $name) !== 1) {
                $issues[] = new ValidationIssue('Use only letters, numbers and underscores in the name, starting with a letter.', $key, 'name', "Node '{$key}': config.name must start with a letter or underscore and contain only letters, numbers and underscores.");
            }

            if ($isInput && $name !== '') {
                if (isset($inputNames[$name])) {
                    $issues[] = new ValidationIssue("Another Input step is already named \"{$name}\". Give each input its own name.", $key, 'name', "Node '{$key}': input name '{$name}' is already used by node '{$inputNames[$name]}'.");
                } else {
                    $inputNames[$name] = $key;
                }
            }

            if ($isInput && WorkflowInputNode::typeOf($config) === InterfaceFieldType::Select && array_filter(Cast::strings($config['options'] ?? []), fn (string $option): bool => trim($option) !== '') === []) {
                $issues[] = new ValidationIssue('Add at least one choice for this dropdown.', $key, 'options', "Node '{$key}': a select input needs config.options.");
            }

            if ($isOutput && trim(Cast::string($config['value'] ?? '')) === '' && ! is_array($config['value'] ?? null)) {
                $issues[] = new ValidationIssue('Choose what this output returns.', $key, 'value', "Node '{$key}': config.value is required.");
            }
        }

        return $issues;
    }

    /**
     * Get a graph's steps of one type.
     *
     * @param  Graph  $graph
     *
     * @return list<GraphNode>
     */
    private static function nodesOfType(array $graph, string $type): array
    {
        return array_values(array_filter($graph['nodes'], fn (array $node): bool => $node['type'] === $type));
    }

    /**
     * Sort steps top to bottom, then left to right, when they carry canvas positions.
     *
     * @param  list<GraphNode>  $nodes
     *
     * @return list<GraphNode>
     */
    private static function ordered(array $nodes): array
    {
        $place = fn (array $node): array => [Cast::float(data_get($node, 'position.y', PHP_FLOAT_MAX)), Cast::float(data_get($node, 'position.x', PHP_FLOAT_MAX))];

        usort($nodes, fn (array $first, array $second): int => $place($first) <=> $place($second));

        return $nodes;
    }
}
