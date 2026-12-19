<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_subscriber_tags', category: 'kit')]
class KitListSubscriberTagsNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Subscriber Tags';
    }

    public function description(): string
    {
        return 'Lists the tags a subscriber has.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->subscriberId($context, $config);
        $tags = $this->listAll($context, $config, "/subscribers/{$id}/tags", 'tags', [], 1000);

        return ['tags' => array_map(fn (array $tag): array => ['id' => $tag['id'] ?? null, 'name' => $tag['name'] ?? null, 'tagged_at' => $tag['created_at'] ?? null], $tags), 'count' => count($tags)];
    }
}
