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

/** Branches into one of several named outcomes, by the first route whose condition matches. */
#[AsNode(type: 'router', category: 'flow-logic', icon: 'route-01')]
final class RouterNode implements DeclaresEffect, Node
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Router';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Branches into one of several named outcomes based on evaluating conditions in order.';
    }

    /** Routing changes nothing outside the app. */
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
        return ['type' => 'object', 'required' => ['conditions'], 'properties' => [
            'conditions' => [
                'type' => 'array',
                'title' => 'Routes',
                'description' => 'Checked top to bottom; the first match picks the branch.',
                'x-widget' => 'list',
                'items' => ['type' => 'object', 'required' => ['path', 'operator', 'result'], 'properties' => [
                    'path' => Field::text('Value to check', 'A path into the run, e.g. input.status or nodes.fetch.output.total.', 'input.status'),
                    'operator' => Field::select('Condition', ConditionEvaluator::OPERATORS, default: 'equals'),
                    'value' => ['title' => 'Compare to', 'description' => 'Not needed for Is empty, Is not empty, Is true or Is false.', 'x-widget' => 'text'],
                    'result' => Field::text('Branch', 'The branch label this route sends the run down.', 'approved'),
                ]],
            ],
        ]];
    }

    /** Pick the first matching route's branch, or default. */
    public function execute(NodeContext $context, array $config): array
    {
        foreach (Cast::rows($config['conditions'] ?? []) as $condition) {
            if (ConditionEvaluator::matches(Arr::get($context->input, Cast::string($condition['path'] ?? '')), Cast::string($condition['operator'] ?? 'equals'), $condition['value'] ?? null)) {
                return ['result' => Cast::string($condition['result'] ?? '')];
            }
        }

        return ['result' => 'default'];
    }
}
