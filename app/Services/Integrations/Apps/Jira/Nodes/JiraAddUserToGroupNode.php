<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_add_user_to_group', category: 'jira')]
class JiraAddUserToGroupNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Add User to Group';
    }

    public function description(): string
    {
        return 'Adds a person to a user group.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['group', 'user'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'group' => Field::dynamic('Group', 'jira.groups', 'Pick a group, or give its name.', 'jira-developers'),
                'user' => Field::dynamic('Person', 'jira.users', 'Pick someone, or give an email, name or account id.', 'ada@acme.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $account = $this->resolveUser($context, $config, $this->requiredString($config, 'user', 'The person'));
        $group = $this->requiredString($config, 'group', 'The group');

        $this->request($context, $config, 'POST', '/group/user', ['groupname' => $group], ['accountId' => $account]);

        return ['group' => $group, 'account_id' => $account, 'added' => true];
    }
}
