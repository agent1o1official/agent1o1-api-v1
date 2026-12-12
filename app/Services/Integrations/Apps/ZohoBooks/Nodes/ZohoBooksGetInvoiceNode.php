<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_get_invoice', category: 'zoho_books')]
class ZohoBooksGetInvoiceNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Get Invoice';
    }

    public function description(): string
    {
        return 'Reads an invoice with its lines. Says whether it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        $response = $this->booksResponse($context, $config, 'GET', "/invoices/{$id}");

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);
        $invoice = (array) $response->json('invoice');

        return [...$this->shapeInvoice(Cast::array($invoice)), 'lines' => array_map(fn (array $line): array => ['item_id' => $line['item_id'] ?? null, 'name' => $line['name'] ?? null, 'description' => $line['description'] ?? null, 'rate' => $line['rate'] ?? null, 'quantity' => $line['quantity'] ?? null, 'total' => $line['item_total'] ?? null], array_values(array_filter((array) ($invoice['line_items'] ?? []), is_array(...)))), 'found' => true];
    }
}
