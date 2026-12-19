<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_list_issues', category: 'linear')]
class LinearListIssuesNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: List Issues';
    }

    public function description(): string
    {
        return 'Lists issues, optionally narrowed by team, status, project, priority, labels or assignee.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->issueFilterFields(),
                'order_by' => Field::select('Sort by', ['updatedAt' => 'Recently updated', 'createdAt' => 'Recently created'], default: 'updatedAt'),
                'limit' => Field::integer('Max results', null, 10, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $orderBy = ($config['order_by'] ?? 'updatedAt') === 'createdAt' ? 'createdAt' : 'updatedAt';

        $issues = $this->listAll($context, $config, $this->issuesQuery($orderBy), ['filter' => $this->issueFilter($context, $config) ?: null], 'issues', $this->limit($config, 10));

        return ['issues' => array_map($this->shapeIssue(...), Cast::rows($issues)), 'count' => count($issues)];
    }
}
