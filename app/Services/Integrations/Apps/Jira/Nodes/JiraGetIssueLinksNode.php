<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_issue_links', category: 'jira')]
class JiraGetIssueLinksNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Issue Links';
    }

    public function description(): string
    {
        return 'Lists the issues linked to an issue, and how.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),
                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $answer = $this->request($context, $config, 'GET', '/issue/'.rawurlencode($this->issueKey($config)), ['fields' => 'issuelinks']);

        $links = [];

        foreach (Cast::rows(data_get($answer, 'fields.issuelinks') ?? []) as $link) {
            $outward = isset($link['outwardIssue']);
            $other = (array) ($link[$outward ? 'outwardIssue' : 'inwardIssue'] ?? []);

            $links[] = [
                'id' => data_get($link, 'id'),
                'type' => data_get($link, 'type.name'),
                'relationship' => data_get($link, 'type.'.($outward ? 'outward' : 'inward')),
                'direction' => $outward ? 'outward' : 'inward',
                'issue_key' => $other['key'] ?? null,
                'issue_summary' => data_get($other, 'fields.summary'),
                'issue_status' => data_get($other, 'fields.status.name'),
            ];
        }

        return ['links' => $links, 'count' => count($links)];
    }
}
