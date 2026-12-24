<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_filters', category: 'jira')]
class JiraListFiltersNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Saved Filters';
    }

    public function description(): string
    {
        return 'Lists the saved filters the account can use, with their JQL.';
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

                'query' => Field::text('Name contains', 'Only filters whose name has this text.'),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $filters = $this->listPages($context, $config, '/filter/search', ['filterName' => $config['query'] ?? null, 'expand' => 'jql'], 'values', $this->limit($config, 50, 500));

        return ['filters' => array_map(fn (array $filter): array => ['id' => $filter['id'] ?? null, 'name' => $filter['name'] ?? null, 'jql' => $filter['jql'] ?? null, 'owner' => data_get($filter, 'owner.displayName'), 'description' => $filter['description'] ?? null], $filters), 'count' => count($filters)];
    }
}
