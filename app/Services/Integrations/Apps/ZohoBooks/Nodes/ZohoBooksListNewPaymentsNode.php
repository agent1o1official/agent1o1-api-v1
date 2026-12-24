<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_list_new_payments', category: 'zoho_books')]
class ZohoBooksListNewPaymentsNode extends AbstractZohoBooksRecordTriggerNode
{
    public function name(): string
    {
        return 'Zoho Books: List New Payments';
    }

    public function description(): string
    {
        return 'Lists the customer payments recorded lately, newest first. As a trigger it starts the flow for each one. Checked every few minutes.';
    }

    protected function path(): string
    {
        return '/customerpayments';
    }

    protected function collection(): string
    {
        return 'customerpayments';
    }

    protected function shape(array $record): array
    {
        return $this->shapePayment($record);
    }

    public function triggerName(): string
    {
        return 'Zoho Books: Payment received';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a customer payment is recorded in Zoho Books. Checked every few minutes.';
    }
}
