<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_users', category: 'jira')]
class JiraListUsersNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Users';
    }

    public function description(): string
    {
        return 'Lists the people of the Jira site, or finds some by name or email.';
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

                'query' => Field::text('Name or email contains', 'Leave empty to list everyone.'),
                'include_inactive' => Field::boolean('Include people who left'),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $limit = $this->limit($config, 50, 500);

        $users = filled($config['query'] ?? null)
            ? array_values(array_filter($this->request($context, $config, 'GET', '/user/search', ['query' => Cast::string($config['query']), 'maxResults' => min(100, $limit)]), is_array(...)))
            : $this->listPages($context, $config, '/users/search', [], null, $limit);

        $users = array_values(array_filter($users, fn (array $user): bool => ($user['accountType'] ?? 'atlassian') === 'atlassian' && (($config['include_inactive'] ?? false) === true || ($user['active'] ?? true) === true)));

        return ['users' => array_map($this->shapeUser(...), Cast::rows($users)), 'count' => count($users)];
    }
}
