<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_upsert_contact', category: 'sendgrid')]
class SendGridUpsertContactNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Add or Update Contact';
    }

    public function description(): string
    {
        return 'Adds a marketing contact, or updates the one with that email, and puts them on lists. SendGrid does this in the background, so the contact can take a minute to show.';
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
                'city' => Field::advanced(Field::text('City')),
                'country' => Field::advanced(Field::text('Country')),
                'custom_fields' => Field::advanced(Field::json('Custom fields (JSON)', 'By field id, e.g. {"e1_T": "Acme"}. Ids are in SendGrid > Marketing > Custom Fields.')),
                'list_ids' => Field::dynamic('Add to lists', 'sendgrid.lists', null, 'Newsletter', multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $email = $this->email($config);
        $listIds = array_values(array_filter(array_map(fn (mixed $value): string => trim(Cast::string($value)), is_array($config['list_ids'] ?? null) ? $config['list_ids'] : explode(',', Cast::string($config['list_ids'] ?? '')))));

        $result = (array) $this->sendgrid($context, $config, 'PUT', '/marketing/contacts', [
            'list_ids' => $listIds === [] ? null : $listIds,
            'contacts' => [$this->withoutNulls([
                'email' => $email,
                'first_name' => filled($config['first_name'] ?? null) ? Cast::string($config['first_name']) : null,
                'last_name' => filled($config['last_name'] ?? null) ? Cast::string($config['last_name']) : null,
                'phone_number' => filled($config['phone'] ?? null) ? Cast::string($config['phone']) : null,
                'city' => filled($config['city'] ?? null) ? Cast::string($config['city']) : null,
                'country' => filled($config['country'] ?? null) ? Cast::string($config['country']) : null,
                'custom_fields' => $this->decoded($config['custom_fields'] ?? null, 'The custom fields'),
            ])],
        ]);

        return ['queued' => true, 'job_id' => $result['job_id'] ?? null, 'email' => $email];
    }
}
