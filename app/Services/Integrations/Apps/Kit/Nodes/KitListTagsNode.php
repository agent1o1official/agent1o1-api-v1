<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_tags', category: 'kit')]
class KitListTagsNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Tags';
    }

    public function description(): string
    {
        return 'Lists the account\'s tags.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tags = $this->listAll($context, $config, '/tags', 'tags', [], 1000);

        return ['tags' => array_map(fn (array $tag): array => ['id' => $tag['id'] ?? null, 'name' => $tag['name'] ?? null, 'created_at' => $tag['created_at'] ?? null], $tags), 'count' => count($tags)];
    }
}
