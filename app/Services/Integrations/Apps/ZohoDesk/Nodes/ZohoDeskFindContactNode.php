<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_find_contact', category: 'zoho_desk')]
class ZohoDeskFindContactNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Find Contact by Email';
    }

    public function description(): string
    {
        return 'Finds a contact by email address. Says whether one was found.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->deskResponse($context, $config, 'GET', '/contacts/search', ['email' => $this->email($config), 'limit' => 1]);

        if ($response->status() !== 204) {
            $this->assertOk($response);
        }

        $contact = (array) ($response->json('data.0') ?? []);

        return $contact === [] ? ['found' => false] : [...$this->shapeContact(Cast::array($contact)), 'found' => true];
    }
}
