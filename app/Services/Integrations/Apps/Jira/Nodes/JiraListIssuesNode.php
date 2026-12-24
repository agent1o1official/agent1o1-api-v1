<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'jira_list_issues', category: 'jira')]
class JiraListIssuesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Issues';
    }

    public function description(): string
    {
        return 'Lists issues chosen by fields, a JQL query or a saved filter.';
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

                ...$this->issueFilterFields(),
                'order_by' => Field::select('Sort by', ['updated DESC' => 'Recently updated', 'created DESC' => 'Recently created', 'priority DESC' => 'Highest priority', 'key ASC' => 'Issue key'], default: 'updated DESC'),
                'limit' => Field::integer('Max results', null, 10, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $where = $this->filterJql($context, $config);

        if ($where === '') {
            throw new InvalidArgumentException('Choose a project or another filter: Jira does not search every issue at once.');
        }

        $order = in_array(Cast::string($config['order_by'] ?? ''), ['updated DESC', 'created DESC', 'priority DESC', 'key ASC'], true) ? Cast::string($config['order_by']) : 'updated DESC';
        $issues = $this->searchIssues($context, $config, "{$where} ORDER BY {$order}", $this->limit($config, 10, 500));

        return ['issues' => $issues, 'count' => count($issues)];
    }
}
