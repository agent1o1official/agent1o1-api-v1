<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_issue_link_types', category: 'jira')]
class JiraListIssueLinkTypesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Issue Link Types';
    }

    public function description(): string
    {
        return 'Lists the ways issues can be linked (Blocks, Duplicate, Relates...).';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $types = array_values(array_filter((array) ($this->request($context, $config, 'GET', '/issueLinkType')['issueLinkTypes'] ?? []), is_array(...)));

        return ['link_types' => array_map(fn (array $type): array => ['id' => $type['id'] ?? null, 'name' => $type['name'] ?? null, 'inward' => $type['inward'] ?? null, 'outward' => $type['outward'] ?? null], $types), 'count' => count($types)];
    }
}
