<?php

declare(strict_types=1);

namespace App\Data\Billing;

/** One page of a workspace's invoices, newest first, and the cursor for the next page. */
final readonly class InvoicePage
{
    /**
     * @param  list<InvoiceData>  $invoices
     */
    public function __construct(
        public array $invoices,
        public ?string $nextCursor,
    ) {}
}
