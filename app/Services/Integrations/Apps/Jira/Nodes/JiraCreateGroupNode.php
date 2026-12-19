<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_create_group', category: 'jira')]
class JiraCreateGroupNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Create Group';
    }

    public function description(): string
    {
        return 'Creates a user group.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'name' => Field::text('Group name'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $group = $this->request($context, $config, 'POST', '/group', [], ['name' => $this->requiredString($config, 'name', 'The group name')]);

        return ['id' => $group['groupId'] ?? null, 'name' => $group['name'] ?? null];
    }
}
