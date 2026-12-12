<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_service_desks', category: 'jira')]
class JiraListServiceDesksNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Service Desks';
    }

    public function description(): string
    {
        return 'Lists the Jira Service Management service desks the account can see.';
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

                'limit' => Field::integer('Max results', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $desks = $this->listDeskPages($context, $config, '/servicedesk', [], $this->limit($config, 50, 200));

        return ['service_desks' => array_map(fn (array $desk): array => ['id' => $desk['id'] ?? null, 'project_id' => $desk['projectId'] ?? null, 'project_key' => $desk['projectKey'] ?? null, 'name' => $desk['projectName'] ?? null], $desks), 'count' => count($desks)];
    }
}
