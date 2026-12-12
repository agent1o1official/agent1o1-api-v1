<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_list_new_invoices', category: 'zoho_books')]
class ZohoBooksListNewInvoicesNode extends AbstractZohoBooksRecordTriggerNode
{
    public function name(): string
    {
        return 'Zoho Books: List New Invoices';
    }

    public function description(): string
    {
        return 'Lists the invoices created lately, newest first. As a trigger it starts the flow for each one. Checked every few minutes.';
    }

    protected function path(): string
    {
        return '/invoices';
    }

    protected function collection(): string
    {
        return 'invoices';
    }

    protected function shape(array $record): array
    {
        return $this->shapeInvoice($record);
    }

    public function triggerName(): string
    {
        return 'Zoho Books: New invoice';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when an invoice is created in Zoho Books. Checked every few minutes.';
    }
}
