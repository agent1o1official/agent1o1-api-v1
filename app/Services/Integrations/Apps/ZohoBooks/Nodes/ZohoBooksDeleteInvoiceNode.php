<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_delete_invoice', category: 'zoho_books')]
class ZohoBooksDeleteInvoiceNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Delete Invoice';
    }

    public function description(): string
    {
        return 'Deletes an invoice that has no payments. Voiding keeps the record.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['invoice_id'],
            'properties' => [
                ...$this->credentialFields(),
                'invoice_id' => Field::text('Invoice id', 'An id from a previous step (a long number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'invoice_id', 'The invoice');
        $response = $this->booksResponse($context, $config, 'DELETE', "/invoices/{$id}");

        if ($response->status() === 404) {
            return ['deleted' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return ['deleted' => true, 'id' => $id];
    }
}
