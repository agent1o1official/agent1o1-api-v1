<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_issue_types', category: 'jira')]
class JiraListIssueTypesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Issue Types';
    }

    public function description(): string
    {
        return 'Lists the issue types of a project, or every type of the site.';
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

                'project' => Field::dynamic('Project', 'jira.projects', 'Only the types this project offers. Leave empty for every type.', 'APP'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $types = filled($config['project'] ?? null)
            ? array_values(array_filter((array) ($this->request($context, $config, 'GET', '/issue/createmeta/'.rawurlencode($this->projectKey($config)).'/issuetypes', ['maxResults' => 100])['issueTypes'] ?? []), is_array(...)))
            : array_values(array_filter($this->request($context, $config, 'GET', '/issuetype'), is_array(...)));

        return ['issue_types' => array_map(fn (array $type): array => ['id' => $type['id'] ?? null, 'name' => $type['name'] ?? null, 'description' => $type['description'] ?? null, 'subtask' => $type['subtask'] ?? false, 'hierarchy_level' => $type['hierarchyLevel'] ?? null], $types), 'count' => count($types)];
    }
}
