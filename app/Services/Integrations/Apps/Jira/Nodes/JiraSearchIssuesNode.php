<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_search_issues', category: 'jira')]
class JiraSearchIssuesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Search Issues (JQL)';
    }

    public function description(): string
    {
        return 'Finds issues with a JQL query.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['jql'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'jql' => Field::textarea('JQL', 'A Jira Query Language search, e.g. project = APP AND status = "In Progress" ORDER BY updated DESC.', 'project = APP AND priority = High'),
                'fields' => Field::advanced(Field::text('Fields to read', 'Comma-separated Jira field ids. Leave empty for the usual ones.')),
                'limit' => Field::integer('Max results', null, 25, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $fields = $this->csv($config['fields'] ?? null);
        $issues = $this->searchIssues($context, $config, $this->requiredString($config, 'jql', 'The JQL query'), $this->limit($config, 25, 500), $fields === [] ? null : $fields);

        return ['issues' => $issues, 'count' => count($issues)];
    }
}
