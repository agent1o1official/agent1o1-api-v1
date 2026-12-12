<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_get_contact', category: 'zoho')]
class ZohoGetContactNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Get Contact';
    }

    public function description(): string
    {
        return 'Reads a contact by id. Says whether it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Record id', 'An id from a previous step.'),
                'read_fields' => Field::advanced(Field::list('More fields to read', 'API names, one per row.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->recordId($config);
        $response = $this->zohoResponse($context, $config, 'GET', "/Contacts/{$id}", ['fields' => implode(',', $this->selectFields($config, self::MODULES['Contacts']))]);

        if (in_array($response->status(), [204, 404], true)) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeRecord(Cast::array($response->json('data.0') ?? [])), 'found' => true];
    }
}
