<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_my_issues', category: 'jira')]
class JiraGetMyIssuesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get My Issues';
    }

    public function description(): string
    {
        return 'Lists the issues assigned to the connected account.';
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

                'include_resolved' => Field::boolean('Include resolved issues'),
                'project' => Field::dynamic('Project', 'jira.projects', 'Only issues of this project.', 'APP'),
                'limit' => Field::integer('Max results', null, 25, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $clauses = ['assignee = currentUser()'];

        if (($config['include_resolved'] ?? false) !== true) {
            $clauses[] = 'resolution = Unresolved';
        }

        if (filled($config['project'] ?? null)) {
            $clauses[] = 'project = '.$this->jqlString($this->projectKey($config));
        }

        $issues = $this->searchIssues($context, $config, implode(' AND ', $clauses).' ORDER BY updated DESC', $this->limit($config, 25, 500));

        return ['issues' => $issues, 'count' => count($issues)];
    }
}
