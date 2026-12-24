<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_delete_webhook_endpoint', category: 'stripe')]
class StripeDeleteWebhookEndpointNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Delete Webhook Endpoint';
    }

    public function description(): string
    {
        return 'Removes a webhook endpoint.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['endpoint_id'],
            'properties' => [
                ...$this->credentialFields(),
                'endpoint_id' => Field::text('Endpoint ID', null, 'we_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $endpoint = $this->stripeId($config, 'endpoint_id', 'we', 'webhook endpoint id');
        $result = $this->stripe($context, $config, 'DELETE', "/webhook_endpoints/{$endpoint}");

        return ['deleted' => (bool) ($result['deleted'] ?? false), 'endpoint_id' => $endpoint];
    }
}
