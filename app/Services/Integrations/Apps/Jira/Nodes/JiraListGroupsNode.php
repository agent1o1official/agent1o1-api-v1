<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_groups', category: 'jira')]
class JiraListGroupsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Groups';
    }

    public function description(): string
    {
        return 'Lists the user groups of the Jira site.';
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
                ...$this->siteFields(),

                'query' => Field::text('Name contains', 'Only groups whose name has this text.'),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $groups = $this->listPages($context, $config, '/group/bulk', ['query' => $config['query'] ?? null], 'values', $this->limit($config, 50, 500));

        return ['groups' => array_map(fn (array $group): array => ['id' => $group['groupId'] ?? null, 'name' => $group['name'] ?? null], $groups), 'count' => count($groups)];
    }
}
