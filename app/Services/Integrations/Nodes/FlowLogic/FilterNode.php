<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\ConditionEvaluator;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Arr;

/** A gate: passes or fails by checking one value of the run against a condition. */
#[AsNode(type: 'filter', category: 'flow-logic', icon: 'filter')]
final class FilterNode implements DeclaresEffect, Node
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Filter';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'A binary gate: passes or fails based on comparing a context value against a condition.';
    }

    /** Checking changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['path', 'operator'], 'properties' => [
            'path' => Field::text('Value to check', 'A path into the run, e.g. input.status or nodes.fetch.output.total.', 'input.status'),
            'operator' => Field::select('Condition', ConditionEvaluator::OPERATORS, default: 'equals'),
            'value' => ['title' => 'Compare to', 'description' => 'Not needed for Is empty, Is not empty, Is true or Is false.', 'x-widget' => 'text'],
        ]];
    }

    /** Check the value; the result names the branch, passed or failed. */
    public function execute(NodeContext $context, array $config): array
    {
        $passed = ConditionEvaluator::matches(Arr::get($context->input, Cast::string($config['path'] ?? '')), Cast::string($config['operator'] ?? 'equals'), $config['value'] ?? null);

        return ['result' => $passed ? 'passed' : 'failed', 'passed' => $passed];
    }
}
