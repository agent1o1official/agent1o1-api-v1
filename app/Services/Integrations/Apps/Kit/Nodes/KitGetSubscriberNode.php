<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_get_subscriber', category: 'kit')]
class KitGetSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Get Subscriber';
    }

    public function description(): string
    {
        return 'Gets a subscriber by email or id, with their state and custom fields.';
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

        return $this->shapeSubscriber(Cast::array(data_get((array) $this->kit($context, $config, 'GET', "/subscribers/{$id}"), 'subscriber') ?? []));
    }
}
