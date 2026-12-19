<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_get_bill', category: 'zoho_books')]
class ZohoBooksGetBillNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Get Bill';
    }

    public function description(): string
    {
        return 'Reads a bill. Says whether it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['bill_id'],
            'properties' => [
                ...$this->credentialFields(),
                'bill_id' => Field::text('Bill id', 'An id from a previous step (a long number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'bill_id', 'The bill');
        $response = $this->booksResponse($context, $config, 'GET', "/bills/{$id}");

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeBill(Cast::array($response->json('bill'))), 'found' => true];
    }
}
