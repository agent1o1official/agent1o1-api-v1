<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_tags', category: 'asana')]
class AsanaListTagsNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Tags';
    }

    public function description(): string
    {
        return 'Lists the tags of a workspace.';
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
                'workspace_id' => $this->workspaceField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tags = $this->listAll($context, $config, '/tags', ['workspace' => $this->workspace($context, $config), 'opt_fields' => 'name,color'], 500);

        return ['tags' => array_map(fn (array $tag): array => ['id' => $tag['gid'] ?? null, 'name' => $tag['name'] ?? null, 'color' => $tag['color'] ?? null], $tags), 'count' => count($tags)];
    }
}
