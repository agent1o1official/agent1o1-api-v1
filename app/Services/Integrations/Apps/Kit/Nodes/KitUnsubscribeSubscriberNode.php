<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_unsubscribe_subscriber', category: 'kit')]
class KitUnsubscribeSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Unsubscribe Subscriber';
    }

    public function description(): string
    {
        return 'Unsubscribes a subscriber from all your emails.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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

        $this->kit($context, $config, 'POST', "/subscribers/{$id}/unsubscribe");

        return ['unsubscribed' => true, 'subscriber_id' => $id];
    }
}
