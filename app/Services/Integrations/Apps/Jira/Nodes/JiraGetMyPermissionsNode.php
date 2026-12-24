<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_my_permissions', category: 'jira')]
class JiraGetMyPermissionsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get My Permissions';
    }

    public function description(): string
    {
        return 'Checks what the connected account may do, in a project or on an issue.';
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

                'project' => Field::dynamic('Project', 'jira.projects', 'Check in this project.', 'APP'),
                'issue' => Field::text('Issue', 'Or check on this issue, e.g. APP-123.'),
                'permissions' => Field::text('Permissions', 'Comma-separated permission keys.', 'CREATE_ISSUES, EDIT_ISSUES, ADD_COMMENTS'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $keys = $this->csv($config['permissions'] ?? null) ?: ['BROWSE_PROJECTS', 'CREATE_ISSUES', 'EDIT_ISSUES', 'ADD_COMMENTS', 'ASSIGN_ISSUES', 'TRANSITION_ISSUES', 'DELETE_ISSUES', 'ADMINISTER_PROJECTS'];

        $answer = $this->request($context, $config, 'GET', '/mypermissions', [
            'projectKey' => filled($config['project'] ?? null) ? $this->projectKey($config) : null,
            'issueKey' => filled($config['issue'] ?? null) ? $this->issueKey($config) : null,
            'permissions' => implode(',', $keys),
        ]);

        $permissions = [];

        foreach ((array) ($answer['permissions'] ?? []) as $key => $permission) {
            $permissions[Cast::string($key)] = (bool) (data_get($permission, 'havePermission') ?? false);
        }

        return ['permissions' => $permissions, 'granted' => array_keys(array_filter($permissions))];
    }
}
