<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_get_contact', category: 'zoho_books')]
class ZohoBooksGetContactNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Get Contact';
    }

    public function description(): string
    {
        return 'Reads a customer or vendor. Says whether it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['contact_id'],
            'properties' => [
                ...$this->credentialFields(),
                'contact_id' => Field::text('Contact id', 'An id from a previous step (a long number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'contact_id', 'The contact');
        $response = $this->booksResponse($context, $config, 'GET', "/contacts/{$id}");

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeContact(Cast::array($response->json('contact'))), 'found' => true];
    }
}
