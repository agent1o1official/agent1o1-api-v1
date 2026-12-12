<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Data\Billing\InvoiceData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show an invoice, amounts in cents.
 *
 * @property InvoiceData $resource
 */
final class InvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;

        return [
            'id' => $invoice->id,
            'gateway' => $invoice->gateway->value,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'currency' => $invoice->currency,
            'description' => $invoice->description,
            'total' => $invoice->total,
            'subtotal' => $invoice->subtotal,
            'tax' => $invoice->tax,
            'amount_due' => $invoice->amountDue,
            'date' => $invoice->date->toIso8601String(),
            'due_date' => $invoice->dueDate?->toIso8601String(),
            'hosted_invoice_url' => $invoice->hostedUrl,
            'invoice_pdf' => $invoice->pdfUrl,
        ];
    }
}
