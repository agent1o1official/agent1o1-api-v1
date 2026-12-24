<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_list_payments', category: 'zoho_books')]
class ZohoBooksListPaymentsNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: List Payments';
    }

    public function description(): string
    {
        return 'Lists the payments received from customers, newest first.';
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
                'customer_id' => Field::advanced($this->customerField()),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $payments = $this->listAll($context, $config, '/customerpayments', 'customerpayments', array_filter([
            'customer_id' => $this->optionalId($config, 'customer_id', 'The customer'),
            'sort_column' => 'created_time',
            'sort_order' => 'D',
        ], fn (mixed $value): bool => $value !== null), $this->limit($config, 50));

        return ['payments' => array_map($this->shapePayment(...), $payments), 'count' => count($payments)];
    }
}
