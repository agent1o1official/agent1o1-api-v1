<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_priorities', category: 'jira')]
class JiraListPrioritiesNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Priorities';
    }

    public function description(): string
    {
        return 'Lists the priorities issues can have.';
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
        $priorities = $this->listPages($context, $config, '/priority/search', [], 'values', 100);

        return ['priorities' => array_map(fn (array $priority): array => ['id' => $priority['id'] ?? null, 'name' => $priority['name'] ?? null, 'description' => $priority['description'] ?? null], $priorities), 'count' => count($priorities)];
    }
}
