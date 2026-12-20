<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_create_or_update_subscriber', category: 'kit')]
class KitCreateOrUpdateSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Add or Update Subscriber';
    }

    public function description(): string
    {
        return 'Adds a subscriber, or updates their first name and fields if the email is already there. Safe to run twice.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'first_name' => Field::text('First name'),
                'fields' => Field::advanced(Field::json('Custom fields (JSON)', 'Your own subscriber fields by name, e.g. {"company": "Acme"}.')),
                'state' => Field::advanced(Field::select('State', ['active' => 'Active (no confirmation email)', 'inactive' => 'Waiting to confirm'], 'Active adds them straight away; waiting asks them to confirm first where your account does that.', 'inactive')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $state = Cast::string($config['state'] ?? 'inactive');
        $subscriber = (array) (data_get((array) $this->kit($context, $config, 'POST', '/subscribers', [
            'email_address' => $this->email($config),
            'first_name' => filled($config['first_name'] ?? null) ? Cast::string($config['first_name']) : null,
            'state' => in_array($state, ['active', 'inactive'], true) ? $state : null,
            'fields' => $this->decoded($config['fields'] ?? null, 'The custom fields'),
        ]), 'subscriber') ?? []);

        return $this->shapeSubscriber(Cast::array($subscriber));
    }
}
