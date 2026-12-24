<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_untag_subscriber', category: 'kit')]
class KitUntagSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Remove Tag from Subscriber';
    }

    public function description(): string
    {
        return 'Takes a tag off a subscriber.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['tag_id', 'subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'tag_id' => $this->tagField(),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tag = $this->numericId($config, 'tag_id', 'The tag');
        $id = $this->subscriberId($context, $config);

        $this->kit($context, $config, 'DELETE', "/tags/{$tag}/subscribers/{$id}");

        return ['untagged' => true, 'tag_id' => $tag, 'subscriber_id' => $id];
    }
}
