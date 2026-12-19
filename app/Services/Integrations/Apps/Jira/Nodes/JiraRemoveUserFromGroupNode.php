<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_remove_user_from_group', category: 'jira')]
class JiraRemoveUserFromGroupNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Remove User from Group';
    }

    public function description(): string
    {
        return 'Takes a person out of a user group.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->request($context, $config, 'DELETE', '/group/user', ['groupname' => $group, 'accountId' => $account]);

        return ['group' => $group, 'account_id' => $account, 'removed' => true];
    }
}
