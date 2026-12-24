<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_projects', category: 'jira')]
class JiraListProjectsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Projects';
    }

    public function description(): string
    {
        return 'Lists the projects the account can see.';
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

                'query' => Field::text('Name or key contains', 'Only projects matching this text.'),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $projects = $this->listPages($context, $config, '/project/search', ['query' => $config['query'] ?? null, 'expand' => 'description,lead'], 'values', $this->limit($config, 50, 500));

        return ['projects' => array_map($this->shapeProject(...), $projects), 'count' => count($projects)];
    }
}
