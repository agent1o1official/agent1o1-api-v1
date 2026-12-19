<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'stripe_create_webhook_endpoint', category: 'stripe')]
class StripeCreateWebhookEndpointNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Webhook Endpoint';
    }

    public function description(): string
    {
        return 'Sets up a webhook endpoint. Its signing secret is only shown now, in the result.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['url', 'events'],
            'properties' => [
                ...$this->credentialFields(),
                'url' => Field::text('URL', 'Must be https.', 'https://example.com/stripe'),
                'events' => Field::list('Events', 'Event names such as invoice.paid, or * for all of them.', 'invoice.paid'),
                'description' => Field::advanced(Field::text('Description')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $url = $this->requiredString($config, 'url', 'The URL');

        if (! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('The URL must start with https://.');
        }

        $events = array_values(array_filter(array_map(fn (mixed $event): string => trim(Cast::string($event)), (array) ($config['events'] ?? []))));

        if ($events === []) {
            throw new InvalidArgumentException('Name at least one event, or * for all of them.');
        }

        return $this->stripe($context, $config, 'POST', '/webhook_endpoints', [
            'url' => $url,
            'enabled_events' => $events,
            ...$this->filled($config, ['description']),
        ]);
    }
}
