<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_sync_contact', category: 'activecampaign')]
class ActiveCampaignSyncContactNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Add or Update Contact';
    }

    public function description(): string
    {
        return 'Adds a contact, or updates them if the email already exists. Safe to run twice.';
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
                'last_name' => Field::text('Last name'),
                'phone' => Field::advanced(Field::text('Phone')),
                'custom_fields' => Field::advanced(Field::json('Custom fields (JSON)', 'Field id => value, e.g. {"3": "Acme"}. See List Custom Fields for the ids.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $result = (array) $this->ac($context, $config, 'POST', '/contact/sync', ['contact' => array_filter([
            'email' => $this->email($config),
            'firstName' => filled($config['first_name'] ?? null) ? Cast::string($config['first_name']) : null,
            'lastName' => filled($config['last_name'] ?? null) ? Cast::string($config['last_name']) : null,
            'phone' => filled($config['phone'] ?? null) ? Cast::string($config['phone']) : null,
            'fieldValues' => $this->fieldValues($config) ?: null,
        ], fn (mixed $value): bool => $value !== null)]);

        return $this->shapeContact(Cast::array($result['contact'] ?? []), (array) ($result['fieldValues'] ?? []));
    }
}
