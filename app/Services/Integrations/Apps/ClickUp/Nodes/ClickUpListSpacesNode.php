<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_list_spaces', category: 'clickup')]
class ClickUpListSpacesNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: List Spaces';
    }

    public function description(): string
    {
        return 'Lists the spaces of a workspace.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['workspace_id'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $spaces = array_values(array_filter((array) ($this->clickup($context, $config, 'GET', '/team/'.$this->numericId($config, 'workspace_id', 'The workspace').'/space', ['archived' => false])['spaces'] ?? []), is_array(...)));

        return ['spaces' => array_map(fn (array $space): array => ['id' => $space['id'] ?? null, 'name' => $space['name'] ?? null, 'private' => (bool) ($space['private'] ?? false)], $spaces), 'count' => count($spaces)];
    }
}
