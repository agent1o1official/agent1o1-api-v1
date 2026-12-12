<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_contacts', category: 'zoho_desk')]
class ZohoDeskListContactsNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: List Contacts';
    }

    public function description(): string
    {
        return 'Lists the customer contacts, newest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $contacts = $this->listAll($context, $config, '/contacts', ['sortBy' => '-createdTime'], $this->limit($config, 50));

        return ['contacts' => array_map($this->shapeContact(...), $contacts), 'count' => count($contacts)];
    }
}
